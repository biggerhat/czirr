<?php

namespace App\Http\Controllers;

use App\Http\Requests\Chores\ChoreRequest;
use App\Models\Chore;
use App\Models\ChoreCompletion;
use App\Models\FamilyMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

class ChoreController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();

        $chores = Chore::where('user_id', $ownerId)
            ->with(['assignments.familyMember', 'rotationMembers:id'])
            ->orderBy('name')
            ->get();

        $familyMembers = FamilyMember::where('user_id', $ownerId)
            ->orderBy('name')
            ->get();

        $today = $request->user()->localNow()->toDateString();
        // Include pending ones so a kid's tick stays ticked while it awaits approval.
        $todaysCompletions = ChoreCompletion::withoutGlobalScope('approved')
            ->whereHas('assignment.chore', fn ($q) => $q->where('user_id', $ownerId))
            ->where('completed_date', $today)
            ->get();

        $pendingApprovals = $user->can('chores.edit')
            ? ChoreCompletion::withoutGlobalScope('approved')
                ->where('status', ChoreCompletion::PENDING)
                ->whereHas('assignment.chore', fn ($q) => $q->where('user_id', $ownerId))
                ->with(['assignment.chore:id,name', 'familyMember:id,name,nickname,color'])
                ->orderBy('completed_date')
                ->get()
                ->map(fn (ChoreCompletion $c) => [
                    'id' => $c->id,
                    'chore' => $c->assignment->chore->name,
                    'member' => $c->familyMember->display_name,
                    'color' => $c->familyMember->color,
                    'date' => $c->completed_date->toDateString(),
                    'points' => $c->points_earned,
                    'proof_url' => $c->proof_path ? "/chore-completions/{$c->id}/proof" : null,
                ])->values()
            : [];

        return Inertia::render('chores/Index', [
            'chores' => $chores,
            'familyMembers' => $familyMembers,
            'todaysCompletions' => $todaysCompletions,
            'pendingApprovals' => $pendingApprovals,
            'can' => [
                'create' => $user->can('chores.create'),
                'edit' => $user->can('chores.edit'),
                'delete' => $user->can('chores.delete'),
                'assign' => $user->can('chores.assign'),
            ],
        ]);
    }

    /** The next few weeks of a rotating chore (read-only): who holds it after each Monday's hand-over. */
    public function rotation(Request $request, Chore $chore, \App\Services\ChoreRotationService $rotation): JsonResponse
    {
        abort_unless($chore->user_id === $request->user()->familyOwnerId(), 404);

        return response()->json(['weeks' => $rotation->preview($chore, $request->user()->localNow())]);
    }

    public function store(ChoreRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $owner = $request->user()->familyOwner();
        /** @var Chore $chore */
        $chore = $owner->chores()->create(Arr::except($validated, ['rotation_member_ids']));
        $this->saveRotation($request, $chore, $validated, wasActive: false);

        return response()->json($chore, 201);
    }

    public function update(ChoreRequest $request, Chore $chore): JsonResponse
    {
        if ($chore->user_id !== $request->user()->familyOwnerId()) {
            abort(403);
        }

        $validated = $request->validated();

        $wasActive = $chore->rotates_weekly && ! $chore->rotation_paused;
        $chore->update(Arr::except($validated, ['rotation_member_ids']));
        $this->saveRotation($request, $chore, $validated, $wasActive);

        return response()->json($chore->load('rotationMembers:id'));
    }

    /**
     * Save the rotation pool (in the order given). Switching rotation on — or resuming it — starts a fresh
     * week from today, so the chore never rotates the moment it is turned on.
     *
     * @param  array<string, mixed>  $validated
     */
    private function saveRotation(Request $request, Chore $chore, array $validated, bool $wasActive): void
    {
        if (array_key_exists('rotation_member_ids', $validated)) {
            $chore->rotationMembers()->sync(collect($validated['rotation_member_ids'])->values()->mapWithKeys(fn ($id, $i) => [$id => ['position' => $i]])->all());
        }

        $isActive = $chore->rotates_weekly && ! $chore->rotation_paused;
        if ($isActive && (! $wasActive || ! $chore->last_rotated_on)) {
            $chore->last_rotated_on = $request->user()->localNow()->startOfDay();
            $chore->save();
        }
    }

    public function destroy(Request $request, Chore $chore): JsonResponse
    {
        if ($chore->user_id !== $request->user()->familyOwnerId()) {
            abort(403);
        }

        $chore->delete();

        return response()->json(null, 204);
    }
}
