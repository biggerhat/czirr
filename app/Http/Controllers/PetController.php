<?php

namespace App\Http\Controllers;

use App\Models\Pet;
use App\Models\PetLog;
use App\Models\PetMedication;
use App\Models\PetRecord;
use App\Support\PrivatePhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Pets: the family's animals, their profile and photo. Reads need pets.view, writes pets.create/edit/delete. */
class PetController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        $local = $user->localNow();
        $today = $local->toDateString();
        $dayStart = $local->copy()->startOfDay()->utc();

        $pets = Pet::where('user_id', $ownerId)->orderByDesc('is_active')->orderBy('name')->get();
        $logsToday = PetLog::whereIn('pet_id', $pets->pluck('id'))->where('logged_at', '>=', $dayStart)->get()->groupBy('pet_id');
        $lastFed = PetLog::whereIn('pet_id', $pets->pluck('id'))->where('kind', 'feeding')
            ->selectRaw('pet_id, max(logged_at) as at')->groupBy('pet_id')->pluck('at', 'pet_id');
        $nextDue = PetRecord::whereIn('pet_id', $pets->pluck('id'))->whereNotNull('next_due_on')
            ->orderBy('next_due_on')->get()->groupBy('pet_id')->map(fn (Collection $c) => $c->first());
        $meds = PetMedication::whereIn('pet_id', $pets->pluck('id'))->with(['doses' => fn ($q) => $q->whereCalendarDay('scheduled_on', $today)])->get()->groupBy('pet_id');

        return Inertia::render('pets/Index', [
            'pets' => $pets->map(function (Pet $p) use ($logsToday, $lastFed, $nextDue, $meds, $today) {
                $todays = $logsToday[$p->id] ?? collect();
                $waiting = ($meds[$p->id] ?? collect())->filter(fn (PetMedication $m) => $m->dueOn($today))
                    ->sum(fn (PetMedication $m) => max(0, count($m->times) - $m->doses->count()));

                return [
                    ...\Illuminate\Support\Arr::only($p->toArray(), ['id', 'name', 'species', 'breed', 'birthdate', 'is_active', 'photo_url', 'feeding_times']),
                    'fed_today' => $todays->where('kind', 'feeding')->count(),
                    'walked_today' => $todays->where('kind', 'walk')->count(),
                    'last_fed_at' => ($f = $lastFed->get($p->id)) ? \Illuminate\Support\Carbon::parse($f, 'UTC')->toIso8601String() : null,
                    'meds_waiting' => $waiting,
                    'next_due' => ($d = $nextDue->get($p->id)) ? ['title' => $d->title, 'on' => $d->next_due_on->toDateString()] : null,
                ];
            })->values(),
            'species' => Pet::SPECIES,
            'today' => $today,
            'can' => $this->can($user),
        ]);
    }

    public function show(Request $request, Pet $pet): Response
    {
        $user = $request->user();
        $this->authorizePet($request, $pet);
        $local = $user->localNow();
        $today = $local->toDateString();
        $dayStart = $local->copy()->startOfDay()->utc();

        $records = $pet->records()->orderByDesc('occurred_on')->orderByDesc('id')->get();
        $meds = $pet->medications()->orderByDesc('is_active')->orderBy('name')
            ->with(['doses' => fn ($q) => $q->whereCalendarDay('scheduled_on', $today)->with('giver:id,name')])->get();
        $logs = $pet->logs()->with('author:id,name')->orderByDesc('logged_at')->limit(80)->get();

        $year = (int) $local->year;
        $spend = $records->filter(fn (PetRecord $r) => $r->cost_cents !== null);

        return Inertia::render('pets/Show', [
            // toArray() (not only()) so the date casts serialise as plain Y-m-d.
            'pet' => \Illuminate\Support\Arr::only($pet->toArray(), [
                'id', 'name', 'species', 'breed', 'color', 'sex', 'neutered', 'birthdate', 'adopted_on', 'microchip', 'vet_name',
                'vet_phone', 'insurance_provider', 'insurance_policy', 'food', 'feeding_times', 'allergies', 'notes', 'is_active',
                'passed_on', 'photo_url',
                'sire_name', 'dam_name', 'lineage_notes', 'source_name', 'source_business', 'source_phone', 'source_email', 'source_address', 'source_notes',
            ]),
            'records' => $records->map(fn (PetRecord $r) => [
                'id' => $r->id, 'kind' => $r->kind, 'title' => $r->title, 'occurred_on' => $r->occurred_on->toDateString(),
                'next_due_on' => $r->next_due_on?->toDateString(), 'provider' => $r->provider,
                'cost_cents' => $r->cost_cents, 'notes' => $r->notes,
            ])->values(),
            'medications' => $meds->map(function (PetMedication $m) use ($today) {
                $given = $m->doses->keyBy('time');

                return [
                    'id' => $m->id, 'name' => $m->name, 'dose' => $m->dose, 'times' => $m->times,
                    'starts_on' => $m->starts_on->toDateString(), 'ends_on' => $m->ends_on?->toDateString(),
                    'notes' => $m->notes, 'is_active' => $m->is_active, 'due_today' => $m->dueOn($today),
                    'today' => collect($m->times)->map(fn (string $t) => [
                        'time' => $t, 'given' => $given->has($t), 'by' => $given->get($t)?->giver?->name,
                    ])->values(),
                ];
            })->values(),
            'logs' => $logs->map(fn (PetLog $l) => [
                'id' => $l->id, 'kind' => $l->kind, 'at' => $l->logged_at->toIso8601String(), 'minutes' => $l->minutes,
                'notes' => $l->notes, 'by' => $l->author?->name,
            ])->values(),
            'today_counts' => $pet->logs()->where('logged_at', '>=', $dayStart)->selectRaw('kind, count(*) as n')->groupBy('kind')->pluck('n', 'kind'),
            'weights' => $pet->weights()->orderBy('measured_on')->get()
                ->map(fn ($w) => ['id' => $w->id, 'on' => $w->measured_on->toDateString(), 'kg' => $w->weight_kg])->values(),
            'spend' => [
                'year' => $year,
                'year_cents' => (int) $spend->filter(fn (PetRecord $r) => $r->occurred_on->year === $year)->sum('cost_cents'),
                'total_cents' => (int) $spend->sum('cost_cents'),
                'by_kind' => $spend->groupBy('kind')->map(fn (Collection $c) => (int) $c->sum('cost_cents'))->sortDesc(),
            ],
            'documents' => $pet->documents()->latest()->get()->map(fn ($d) => [
                'id' => $d->id, 'title' => $d->title, 'name' => $d->original_name, 'size' => $d->size, 'mime' => $d->mime,
                'added' => $d->created_at->toDateString(),
            ])->values(),
            'categories' => $user->can('budgeting.create')
                ? \App\Models\BudgetCategory::where('user_id', $user->familyOwnerId())->orderBy('name')->get(['id', 'name'])
                : [],
            'kinds' => ['records' => PetRecord::KINDS, 'logs' => PetLog::KINDS],
            'species' => Pet::SPECIES,
            'today' => $today,
            'can' => $this->can($user),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $pet = $request->user()->familyOwner()->pets()->create($this->validated($request));

        return response()->json(['id' => $pet->id], 201);
    }

    public function update(Request $request, Pet $pet): JsonResponse
    {
        $this->authorizePet($request, $pet);
        $pet->update($this->validated($request));

        return response()->json(['id' => $pet->id]);
    }

    public function destroy(Request $request, Pet $pet): JsonResponse
    {
        $this->authorizePet($request, $pet);
        $pet->delete();

        return response()->json(null, 204);
    }

    // ── photo (private, streamed through an authorised route) ───────────────────────────────

    public function photo(Request $request, Pet $pet): StreamedResponse
    {
        $this->authorizePet($request, $pet);

        return PrivatePhoto::response($pet->photo_path);
    }

    public function storePhoto(Request $request, Pet $pet): JsonResponse
    {
        $this->authorizePet($request, $pet);
        $request->validate(['photo' => PrivatePhoto::RULES]);

        $old = $pet->photo_path;
        $pet->photo_path = PrivatePhoto::store($request->file('photo'), 'pets/'.$pet->user_id);
        $pet->save();
        PrivatePhoto::delete($old);

        return response()->json(['photo_url' => $pet->fresh()->photo_url], 201);
    }

    public function destroyPhoto(Request $request, Pet $pet): JsonResponse
    {
        $this->authorizePet($request, $pet);
        PrivatePhoto::delete($pet->photo_path);
        $pet->photo_path = null;
        $pet->save();

        return response()->json(null, 204);
    }

    // ── helpers shared with the other pet controllers ───────────────────────────────────────

    protected function authorizePet(Request $request, Pet $pet): void
    {
        abort_unless($pet->user_id === $request->user()->familyOwnerId(), 403);
    }

    /** @return array<string, bool> */
    private function can($user): array
    {
        return [
            'create' => $user->can('pets.create'), 'edit' => $user->can('pets.edit'), 'delete' => $user->can('pets.delete'),
            'chore' => $user->can('chores.create'),
        ];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'species' => ['required', Rule::in(Pet::SPECIES)],
            'breed' => ['nullable', 'string', 'max:80'],
            'color' => ['nullable', 'string', 'max:80'],
            'sex' => ['nullable', Rule::in(['male', 'female'])],
            'neutered' => ['boolean'],
            'birthdate' => ['nullable', 'date', 'before_or_equal:today'],
            'adopted_on' => ['nullable', 'date'],
            'microchip' => ['nullable', 'string', 'max:40'],
            'vet_name' => ['nullable', 'string', 'max:120'],
            'vet_phone' => ['nullable', 'string', 'max:40'],
            'insurance_provider' => ['nullable', 'string', 'max:120'],
            'insurance_policy' => ['nullable', 'string', 'max:80'],
            'food' => ['nullable', 'string', 'max:200'],
            'feeding_times' => ['nullable', 'array', 'max:8'],
            'feeding_times.*' => ['required', 'date_format:H:i', 'distinct'],
            'allergies' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['boolean'],
            'passed_on' => ['nullable', 'date'],
            // Record keeping: parents and where the pet came from.
            'sire_name' => ['nullable', 'string', 'max:120'],
            'dam_name' => ['nullable', 'string', 'max:120'],
            'lineage_notes' => ['nullable', 'string', 'max:500'],
            'source_name' => ['nullable', 'string', 'max:120'],
            'source_business' => ['nullable', 'string', 'max:160'],
            'source_phone' => ['nullable', 'string', 'max:40'],
            'source_email' => ['nullable', 'email', 'max:160'],
            'source_address' => ['nullable', 'string', 'max:255'],
            'source_notes' => ['nullable', 'string', 'max:500'],
        ]);
        if (! empty($data['feeding_times'])) {
            sort($data['feeding_times']);
        }

        return $data;
    }
}
