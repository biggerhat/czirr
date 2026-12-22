<?php

namespace App\Http\Controllers;

use App\Http\Requests\Health\HealthRecordRequest;
use App\Models\FamilyMember;
use App\Models\HealthRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Vaccines, check-ups and visits per person. Reuses the `growth.*` permissions (kids view; parents record). */
class HealthRecordController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        $today = $user->localNow()->startOfDay()->toDateString();

        $records = HealthRecord::where('user_id', $ownerId)->orderByDesc('occurred_on')->orderByDesc('id')->limit(1000)->get();
        $due = HealthRecord::openDue($records)->sortBy('next_due_on')->values();

        return Inertia::render('health-records/Index', [
            'today' => $today,
            'members' => FamilyMember::where('user_id', $ownerId)->orderBy('name')->get(['id', 'name', 'nickname', 'color', 'avatar_path', 'updated_at', 'birthdate'])
                ->map(fn (FamilyMember $m) => ['id' => $m->id, 'name' => $m->display_name, 'color' => $m->color, 'avatar_url' => $m->avatar_url, 'birthdate' => $m->birthdate?->toDateString()]),
            'records' => $records->map(fn (HealthRecord $r) => $this->present($r))->values(),
            'due' => $due->map(fn (HealthRecord $r) => $this->present($r) + ['overdue' => $r->next_due_on !== null && $r->next_due_on->toDateString() < $today])->values(),
            'kinds' => HealthRecord::KINDS,
            'can' => ['create' => $user->can('growth.create'), 'delete' => $user->can('growth.delete')],
        ]);
    }

    public function store(HealthRecordRequest $request): JsonResponse
    {
        $record = $request->user()->familyOwner()->healthRecords()->create($request->validated());

        return response()->json(['id' => $record->id], 201);
    }

    public function destroy(Request $request, HealthRecord $record): JsonResponse
    {
        abort_unless($record->user_id === $request->user()->familyOwnerId(), 403);
        $record->delete();

        return response()->json(null, 204);
    }

    /** @return array<string, mixed> */
    private function present(HealthRecord $r): array
    {
        return [
            'id' => $r->id,
            'family_member_id' => $r->family_member_id,
            'kind' => $r->kind,
            'title' => $r->title,
            'occurred_on' => $r->occurred_on->toDateString(),
            'provider' => $r->provider,
            'next_due_on' => $r->next_due_on?->toDateString(),
            'notes' => $r->notes,
        ];
    }
}
