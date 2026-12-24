<?php

namespace App\Services;

use App\Models\ReadingLog;
use App\Models\SchoolItem;
use App\Models\SchoolPoint;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

/**
 * Points for finished school work. Children add and tick their own items, so nothing counts until a parent
 * approves it (parents' own ticks and reading entries are approved on the spot, like chores). One award per
 * item or log, kept even if the item is later deleted.
 */
class SchoolPointsService
{
    /** @var array<int, array{assignment: int, form: int, reading_minutes_per_point: int, reading_max: int}> */
    private array $rates = [];

    /**
     * The family's point values: what a parent saved on the owner, over the defaults in config/school.php.
     *
     * @return array{assignment: int, form: int, reading_minutes_per_point: int, reading_max: int}
     */
    public function rates(int $ownerId): array
    {
        return $this->rates[$ownerId] ??= (function () use ($ownerId) {
            $saved = (array) (User::whereKey($ownerId)->value('school_points') ?: []);
            $d = (array) config('school.points');

            return [
                'assignment' => (int) ($saved['assignment'] ?? $d['assignment']),
                'form' => (int) ($saved['form'] ?? $d['form']),
                'reading_minutes_per_point' => max(1, (int) ($saved['reading_minutes_per_point'] ?? $d['reading_minutes_per_point'])),
                'reading_max' => (int) ($saved['reading_max'] ?? $d['reading_max']),
            ];
        })();
    }

    /** @param array{assignment: int, form: int, reading_minutes_per_point: int, reading_max: int}|null $rates */
    public function itemWorth(SchoolItem $item, ?array $rates = null): int
    {
        $rates ??= $this->rates($item->user_id);

        return $item->kind === 'form' ? $rates['form'] : $rates['assignment'];
    }

    /** @param array{assignment: int, form: int, reading_minutes_per_point: int, reading_max: int}|null $rates */
    public function logWorth(ReadingLog $log, ?array $rates = null): int
    {
        $rates ??= $this->rates($log->user_id);

        return min($rates['reading_max'], intdiv((int) $log->minutes, $rates['reading_minutes_per_point']));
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
        ]);

        try {
            $p->save();
        } catch (UniqueConstraintViolationException) {
            // Two approvals at once: the other one won, so hand back its award instead of failing.
            return SchoolPoint::where($schoolItemId !== null ? 'school_item_id' : 'reading_log_id', $schoolItemId ?? $readingLogId)->firstOrFail();
        }

        return $p;
    }
}
