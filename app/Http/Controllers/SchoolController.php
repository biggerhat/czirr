<?php

namespace App\Http\Controllers;

use App\Http\Requests\School\ReadingLogRequest;
use App\Http\Requests\School\SchoolItemRequest;
use App\Models\FamilyMember;
use App\Models\ReadingLog;
use App\Models\SchoolItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * School tracker: homework and forms with deadlines, plus a reading log. Kids hold view + create
 * (they add things and tick them off); editing and deleting stay with parents.
 */
class SchoolController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        $today = $user->localNow()->startOfDay();
        $weekStart = $today->copy()->startOfWeek(\Carbon\Carbon::MONDAY);

        $items = SchoolItem::where('user_id', $ownerId)
            ->where(fn ($q) => $q->whereNull('done_at')->orWhere('done_at', '>=', $today->copy()->subDays(14)->utc()))
            ->orderByRaw('done_at IS NOT NULL')->orderByRaw('due_on IS NULL')->orderBy('due_on')->orderBy('id')
            ->limit(300)->get();

        $logs = ReadingLog::where('user_id', $ownerId)->whereCalendarDay('read_on', '>=', $today->copy()->subDays(60)->toDateString())
            ->orderByDesc('read_on')->orderByDesc('id')->limit(300)->get();

        $weekMinutes = $logs->filter(fn (ReadingLog $l) => $l->read_on->gte($weekStart))
            ->groupBy('family_member_id')->map(fn ($g) => (int) $g->sum('minutes'));

        return Inertia::render('school/Index', [
            'today' => $today->toDateString(),
            'members' => FamilyMember::where('user_id', $ownerId)->orderBy('name')->get(['id', 'name', 'nickname', 'color', 'avatar_path', 'updated_at'])
                ->map(fn (FamilyMember $m) => ['id' => $m->id, 'name' => $m->display_name, 'color' => $m->color, 'avatar_url' => $m->avatar_url]),
            'items' => $items->map(fn (SchoolItem $i) => [
                'id' => $i->id,
                'family_member_id' => $i->family_member_id,
                'kind' => $i->kind,
                'title' => $i->title,
                'subject' => $i->subject,
                'due_on' => $i->due_on?->toDateString(),
                'notes' => $i->notes,
                'done' => $i->done_at !== null,
            ])->values(),
            'reading' => $logs->map(fn (ReadingLog $l) => [
                'id' => $l->id,
                'family_member_id' => $l->family_member_id,
                'title' => $l->title,
                'read_on' => $l->read_on->toDateString(),
                'minutes' => $l->minutes,
                'notes' => $l->notes,
            ])->values(),
            'week_minutes' => $weekMinutes,
            'can' => [
                'create' => $user->can('school.create'),
                'edit' => $user->can('school.edit'),
                'delete' => $user->can('school.delete'),
            ],
        ]);
    }

    public function storeItem(SchoolItemRequest $request): JsonResponse
    {
        $item = $request->user()->familyOwner()->schoolItems()->create($request->validated());

        return response()->json(['id' => $item->id], 201);
    }

    public function updateItem(SchoolItemRequest $request, SchoolItem $item): JsonResponse
    {
        $this->owned($request, $item);
        $item->update($request->validated());

        return response()->json(null, 204);
    }

    /** Tick off (or reopen) homework / a returned form. Kids may do this; it's why it isn't `school.edit`. */
    public function toggle(Request $request, SchoolItem $item): JsonResponse
    {
        $this->owned($request, $item);
        $item->forceFill(['done_at' => $item->done_at ? null : now()])->save();

        return response()->json(['done' => $item->done_at !== null]);
    }

    public function destroyItem(Request $request, SchoolItem $item): JsonResponse
    {
        $this->owned($request, $item);
        $item->delete();

        return response()->json(null, 204);
    }

    /** Suggests book titles while a reading log is typed (Open Library). Only the typed text leaves the server. */
    public function books(Request $request, \App\Services\BookLookup $lookup): JsonResponse
    {
        $q = (string) $request->validate(['q' => ['required', 'string', 'max:80']])['q'];

        try {
            return response()->json(['books' => $lookup->search($q)]);
        } catch (\RuntimeException) {
            return response()->json(['message' => 'Book suggestions are busy right now. You can type the title in.'], 503);
        }
    }

    public function storeReading(ReadingLogRequest $request): JsonResponse
    {
        $log = $request->user()->familyOwner()->readingLogs()->create($request->validated());

        return response()->json(['id' => $log->id], 201);
    }

    public function destroyReading(Request $request, ReadingLog $reading): JsonResponse
    {
        abort_unless($reading->user_id === $request->user()->familyOwnerId(), 403);
        $reading->delete();

        return response()->json(null, 204);
    }

    private function owned(Request $request, SchoolItem $item): void
    {
        abort_unless($item->user_id === $request->user()->familyOwnerId(), 403);
    }
}
