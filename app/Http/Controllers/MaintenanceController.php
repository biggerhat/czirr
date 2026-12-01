<?php

namespace App\Http\Controllers;

use App\Models\FamilyMember;
use App\Models\MaintenanceTask;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Recurring upkeep (furnace filter, oil change, vet visit…). Reads reuse chores.view, writes chores.edit. */
class MaintenanceController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $today = $user->localNow()->startOfDay();

        $tasks = MaintenanceTask::where('user_id', $user->familyOwnerId())
            ->with(['familyMember:id,name,nickname', 'logs' => fn ($q) => $q->with('doer:id,name')->limit(5)])
            ->orderBy('next_due_on')->orderBy('name')
            ->get()
            ->map(function (MaintenanceTask $t) use ($today) {
                $days = (int) $today->diffInDays($t->next_due_on->copy()->startOfDay(), false);

                return [
                    'id' => $t->id,
                    'name' => $t->name,
                    'category' => $t->category,
                    'notes' => $t->notes,
                    'interval_count' => $t->interval_count,
                    'interval_unit' => $t->interval_unit,
                    'last_done_on' => $t->last_done_on?->toDateString(),
                    'next_due_on' => $t->next_due_on->toDateString(),
                    'days_until' => $days,
                    'status' => $days < 0 ? 'overdue' : ($days <= 14 ? 'soon' : 'later'),
                    'family_member_id' => $t->family_member_id,
                    'assignee' => $t->familyMember?->display_name,
                    'logs' => $t->logs->map(fn ($l) => [
                        'id' => $l->id, 'done_on' => $l->done_on->toDateString(), 'note' => $l->note, 'by' => $l->doer?->name,
                    ])->values(),
                ];
            })->values();

        return Inertia::render('maintenance/Index', [
            'tasks' => $tasks,
            'members' => FamilyMember::where('user_id', $user->familyOwnerId())->orderBy('name')->get(['id', 'name', 'nickname'])
                ->map(fn ($m) => ['id' => $m->id, 'name' => $m->display_name]),
            'today' => $today->toDateString(),
            'can' => ['edit' => $user->can('chores.edit')],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $task = $request->user()->familyOwner()->maintenanceTasks()->create($data);

        return response()->json(['id' => $task->id], 201);
    }

    public function update(Request $request, MaintenanceTask $task): JsonResponse
    {
        $this->authorizeTask($request, $task);
        $task->update($this->validated($request));

        return response()->json(['id' => $task->id]);
    }

    public function destroy(Request $request, MaintenanceTask $task): JsonResponse
    {
        $this->authorizeTask($request, $task);
        $task->delete();

        return response()->json(null, 204);
    }

    /** Mark it done: logs it and pushes the next due date out from the day it was actually done. */
    public function complete(Request $request, MaintenanceTask $task): JsonResponse
    {
        $this->authorizeTask($request, $task);
        $today = $request->user()->localNow()->startOfDay();

        $data = $request->validate([
            'done_on' => ['nullable', 'date', 'before_or_equal:'.$today->toDateString()],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $doneOn = isset($data['done_on']) ? \Carbon\Carbon::parse($data['done_on'])->startOfDay() : $today;

        $log = $task->logs()->make(['done_on' => $doneOn, 'note' => $data['note'] ?? null]);
        $log->done_by = $request->user()->id;
        $log->save();

        // Logging an older date must not drag a later completion's schedule backwards.
        if (! $task->last_done_on || $doneOn->gte($task->last_done_on)) {
            $task->last_done_on = $doneOn;
            $task->next_due_on = $task->dueAfter($doneOn);
            $task->save();
        }

        return response()->json(['next_due_on' => $task->next_due_on->toDateString()]);
    }

    private function authorizeTask(Request $request, MaintenanceTask $task): void
    {
        abort_unless($task->user_id === $request->user()->familyOwnerId(), 403);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $ownerId = $request->user()->familyOwnerId();

        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(MaintenanceTask::CATEGORIES)],
            'notes' => ['nullable', 'string', 'max:20000'],
            'interval_count' => ['required', 'integer', 'min:1', 'max:120'],
            'interval_unit' => ['required', Rule::in(MaintenanceTask::UNITS)],
            'next_due_on' => ['required', 'date'],
            'family_member_id' => ['nullable', 'integer', Rule::exists('family_members', 'id')->where('user_id', $ownerId)],
        ]);
    }
}
