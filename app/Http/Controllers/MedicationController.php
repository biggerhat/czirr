<?php

namespace App\Http\Controllers;

use App\Models\FamilyMember;
use App\Models\Medication;
use App\Models\MedicationDose;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Medications + a shared "was it given?" log. Reuses growth.* (parents manage, kids can look). */
class MedicationController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        $today = $user->localNow()->toDateString();

        $meds = Medication::where('user_id', $ownerId)->with('familyMember:id,name,nickname,color')
            ->orderByDesc('is_active')->orderBy('name')->get();

        $doses = MedicationDose::whereIn('medication_id', $meds->pluck('id'))->whereCalendarDay('scheduled_on', $today)
            ->with('giver:id,name')->get()->groupBy('medication_id');

        $present = $meds->map(function (Medication $m) use ($doses, $today) {
            $given = ($doses[$m->id] ?? collect())->keyBy('time');

            return [
                'id' => $m->id,
                'family_member_id' => $m->family_member_id,
                'member' => $m->familyMember->display_name,
                'color' => $m->familyMember->color,
                'name' => $m->name,
                'dose' => $m->dose,
                'times' => $m->times,
                'starts_on' => $m->starts_on->toDateString(),
                'ends_on' => $m->ends_on?->toDateString(),
                'notes' => $m->notes,
                'is_active' => $m->is_active,
                'due_today' => $m->dueOn($today),
                'today' => collect($m->times)->map(fn (string $t) => [
                    'time' => $t,
                    'given' => $given->has($t),
                    'by' => $given->get($t)?->giver?->name,
                    'at' => $given->get($t)?->given_at->toIso8601String(),
                ])->values(),
            ];
        })->values();

        return Inertia::render('health/Index', [
            'medications' => $present,
            'members' => FamilyMember::where('user_id', $ownerId)->orderBy('name')->get()
                ->map(fn (FamilyMember $m) => ['id' => $m->id, 'name' => $m->display_name]),
            'today' => $today,
            'can' => [
                'create' => $user->can('growth.create'),
                'edit' => $user->can('growth.edit'),
                'delete' => $user->can('growth.delete'),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $med = $request->user()->familyOwner()->medications()->create($this->validated($request));

        return response()->json(['id' => $med->id], 201);
    }

    public function update(Request $request, Medication $medication): JsonResponse
    {
        $this->authorizeMed($request, $medication);
        $medication->update($this->validated($request));

        return response()->json(['id' => $medication->id]);
    }

    public function destroy(Request $request, Medication $medication): JsonResponse
    {
        $this->authorizeMed($request, $medication);
        $medication->delete();

        return response()->json(null, 204);
    }

    /** Mark a scheduled dose as given (or un-mark it if you tapped by mistake). */
    public function dose(Request $request, Medication $medication): JsonResponse
    {
        $this->authorizeMed($request, $medication);
        $user = $request->user();
        $today = $user->localNow()->toDateString();

        $data = $request->validate(['time' => ['required', Rule::in($medication->times)], 'given' => ['required', 'boolean']]);

        $existing = $medication->doses()->whereCalendarDay('scheduled_on', $today)->where('time', $data['time'])->first();

        if ($data['given'] && ! $existing) {
            $dose = $medication->doses()->make(['scheduled_on' => $today, 'time' => $data['time'], 'given_at' => now()]);
            $dose->user_id = $medication->user_id;
            $dose->given_by = $user->id;
            try {
                $dose->save();
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                // Someone else logged it a split second ago — that's the outcome we wanted.
            }
        } elseif (! $data['given'] && $existing) {
            $existing->delete();
        }

        return response()->json(['given' => $data['given']]);
    }

    private function authorizeMed(Request $request, Medication $medication): void
    {
        abort_unless($medication->user_id === $request->user()->familyOwnerId(), 403);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'family_member_id' => ['required', 'integer', Rule::exists('family_members', 'id')->where('user_id', $request->user()->familyOwnerId())],
            'name' => ['required', 'string', 'max:120'],
            'dose' => ['nullable', 'string', 'max:120'],
            'times' => ['required', 'array', 'min:1', 'max:6'],
            'times.*' => ['required', 'date_format:H:i', 'distinct'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ]);
        sort($data['times']);

        return $data;
    }
}
