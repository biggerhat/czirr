<?php

namespace App\Services;

use App\Models\ReadingLog;
use App\Models\SchoolItem;
use App\Models\SchoolPoint;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Points for finished school work. Children add and tick their own items, so nothing counts until a parent
 * approves it (parents' own ticks and reading entries are approved on the spot, like chores). One award per
 * item or log, kept even if the item is later deleted.
 */
class SchoolPointsService
{
    public function itemWorth(SchoolItem $item): int
    {
        return (int) config('school.points.'.($item->kind === 'form' ? 'form' : 'assignment'), 0);
    }

    public function logWorth(ReadingLog $log): int
    {
        $per = max(1, (int) config('school.points.reading_minutes_per_point', 10));

        return min((int) config('school.points.reading_max', 5), intdiv((int) $log->minutes, $per));
    }

    /** Can this still be approved? Only recent work, so enabling points never floods the queue. */
    public function recent(CarbonInterface $when): bool
    {
        return $when->gte(now()->subDays((int) config('school.approve_within_days', 14))->startOfDay());
    }

    public function awardItem(SchoolItem $item, ?int $approvedBy): ?SchoolPoint
    {
        $worth = $this->itemWorth($item);
        if ($item->done_at === null || $worth < 1) {
            return null;
        }

        return SchoolPoint::where('school_item_id', $item->id)->first() ?? $this->write($item->user_id, $item->family_member_id, $worth, $item->title, $approvedBy, schoolItemId: $item->id);
    }

    public function awardLog(ReadingLog $log, ?int $approvedBy): ?SchoolPoint
    {
        $worth = $this->logWorth($log);
        if ($worth < 1) {
            return null;
        }

        return SchoolPoint::where('reading_log_id', $log->id)->first() ?? $this->write($log->user_id, $log->family_member_id, $worth, 'Reading: '.$log->title, $approvedBy, readingLogId: $log->id);
    }

    public function revokeItem(SchoolItem $item): void
    {
        SchoolPoint::where('school_item_id', $item->id)->delete();
    }

    /**
     * Approved points per member, all time or inside a window.
     *
     * @return Collection<int, int> family_member_id => points
     */
    public function totals(int $ownerId, ?CarbonInterface $from = null, ?CarbonInterface $to = null): Collection
    {
        return SchoolPoint::where('user_id', $ownerId)
            ->when($from && $to, fn ($q) => $q->whereBetween('awarded_at', [$from, $to]))
            ->selectRaw('family_member_id, SUM(points) as total')
            ->groupBy('family_member_id')
            ->pluck('total', 'family_member_id')
            ->map(fn ($v) => (int) $v);
    }

    private function write(int $ownerId, int $memberId, int $points, string $reason, ?int $by, ?int $schoolItemId = null, ?int $readingLogId = null): SchoolPoint
    {
        $p = new SchoolPoint;
        $p->forceFill([
            'user_id' => $ownerId, 'family_member_id' => $memberId, 'school_item_id' => $schoolItemId, 'reading_log_id' => $readingLogId,
            'points' => $points, 'reason' => mb_substr($reason, 0, 150), 'approved_by' => $by, 'awarded_at' => now(),
        ])->save();

        return $p;
    }
}
