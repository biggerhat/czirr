<?php

namespace App\Http\Controllers;

use App\Http\Requests\School\ReadingLogRequest;
use App\Http\Requests\School\SchoolItemRequest;
use App\Models\FamilyMember;
use App\Models\ReadingLog;
use App\Models\SchoolItem;
use App\Models\SchoolPoint;
use App\Services\SchoolPointsService;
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

        $points = app(SchoolPointsService::class);
        $rates = $points->rates($ownerId);
        $itemAwards = SchoolPoint::whereIn('school_item_id', $items->pluck('id'))->pluck('points', 'school_item_id');
        $logAwards = SchoolPoint::whereIn('reading_log_id', $logs->pluck('id'))->pluck('points', 'reading_log_id');
        $itemWaiting = fn (SchoolItem $i) => $i->done_at !== null && ! isset($itemAwards[$i->id]) && $points->itemWorth($i, $rates) > 0 && $points->recent($i->done_at);
        $logWaiting = fn (ReadingLog $l) => ! isset($logAwards[$l->id]) && $points->logWorth($l, $rates) > 0 && $points->recent($l->read_on);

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
                'worth' => $points->itemWorth($i, $rates),
                'points' => $itemAwards[$i->id] ?? null,
                'waiting' => $itemWaiting($i),
            ])->values(),
            'reading' => $logs->map(fn (ReadingLog $l) => [
                'id' => $l->id,
                'family_member_id' => $l->family_member_id,
                'title' => $l->title,
                'read_on' => $l->read_on->toDateString(),
                'minutes' => $l->minutes,
                'notes' => $l->notes,
                'worth' => $points->logWorth($l, $rates),
                'points' => $logAwards[$l->id] ?? null,
                'waiting' => $logWaiting($l),
            ])->values(),
            'rates' => $rates,
            'approvals' => $user->can('school.edit') ? $items->filter($itemWaiting)->count() + $logs->filter($logWaiting)->count() : 0,
            'week_minutes' => $weekMinutes,
            'can' => [
                'create' => $user->can('school.create'),
                'edit' => $user->can('school.edit'),
                'delete' => $user->can('school.delete'),
                'points' => $user->can('family.edit'),
            ],
        ]);
    }

    /** The family's own point values for school work. Parents who can edit the family set them. */
    public function savePoints(Request $request): JsonResponse
    {
        $d = $request->validate([
            'assignment' => ['required', 'integer', 'between:0,50'],
            'form' => ['required', 'integer', 'between:0,50'],
            'reading_minutes_per_point' => ['required', 'integer', 'between:1,120'],
            'reading_max' => ['required', 'integer', 'between:0,20'],
        ]);
        $request->user()->familyOwner()->forceFill(['school_points' => $d])->save();

        return response()->json($d);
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

    /**
     * Tick off (or reopen) homework / a returned form. Kids may do this; it's why it isn't `school.edit`. A parent's
     * tick is approved on the spot; a child's waits for approval, and once approved only a parent can reopen it.
     */
    public function toggle(Request $request, SchoolItem $item): JsonResponse
    {
        $this->owned($request, $item);
        $parent = $request->user()->can('school.edit');
        $points = app(SchoolPointsService::class);

        if ($item->done_at) {
            if (SchoolPoint::where('school_item_id', $item->id)->exists()) {
                abort_unless($parent, 403, 'A parent has approved this one, so only a parent can reopen it.');
                $points->revokeItem($item);
            }
            $item->forceFill(['done_at' => null])->save();
        } else {
            $item->forceFill(['done_at' => now()])->save();
            if ($parent) {
                $points->awardItem($item, $request->user()->id);
            }
        }

        return response()->json(['done' => $item->done_at !== null]);
    }

    /** A parent approves finished work, which gives the child its points. */
    public function approveItem(Request $request, SchoolItem $item): JsonResponse
    {
        $this->owned($request, $item);
        $points = app(SchoolPointsService::class);
        abort_unless($item->done_at !== null && $points->recent($item->done_at), 422, 'Only work finished in the last two weeks can be approved.');

        $award = $points->awardItem($item, $request->user()->id);
        abort_unless($award !== null, 422, 'There are no points to give for this one.');

        return response()->json(['points' => $award->points]);
    }

    public function approveReading(Request $request, ReadingLog $reading): JsonResponse
    {
        abort_unless($reading->user_id === $request->user()->familyOwnerId(), 403);
        $points = app(SchoolPointsService::class);
        abort_unless($points->recent($reading->read_on), 422, 'Only reading from the last two weeks can be approved.');

        $award = $points->awardLog($reading, $request->user()->id);
        abort_unless($award !== null, 422, 'Log at least '.$points->rates($reading->user_id)['reading_minutes_per_point'].' minutes of reading to earn a point.');

        return response()->json(['points' => $award->points]);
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
        if ($request->user()->can('school.edit')) {
            app(SchoolPointsService::class)->awardLog($log, $request->user()->id);
        }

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
