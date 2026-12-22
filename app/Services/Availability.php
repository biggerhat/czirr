<?php

namespace App\Services;

use App\Models\Event;
use App\Models\FamilyMember;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Who is busy when. A person is busy during every *timed* event that tags them (or that their login
 * attends). All-day items (birthdays, holidays, bills) never block anyone, and an event that tags nobody
 * says nothing about anybody. Repeating events are expanded like the calendar does.
 */
class Availability
{
    public function __construct(private RecurringEventService $recurring) {}

    /**
     * Timed events in [$from, $to] that involve any of the given family members.
     *
     * @param  list<int>  $memberIds
     * @return list<array{id: int|string, title: string, starts_at: Carbon, ends_at: Carbon, people: list<string>}>
     */
    public function busy(int $ownerId, array $memberIds, CarbonInterface $from, CarbonInterface $to, ?int $excludeEventId = null, string $timezone = 'UTC'): array
    {
        if ($memberIds === []) {
            return [];
        }

        $members = FamilyMember::where('user_id', $ownerId)->whereIn('id', $memberIds)->get(['id', 'name', 'nickname', 'linked_user_id']);
        if ($members->isEmpty()) {
            return [];
        }
        $userIds = $members->pluck('linked_user_id')->filter()->values()->all();

        $events = Event::with(['familyMembers:id,name,nickname', 'attendees:id'])
            ->where('user_id', $ownerId)
            ->where('is_all_day', false)
            ->when($excludeEventId, fn ($q) => $q->where('id', '!=', $excludeEventId)
                ->where(fn ($q) => $q->whereNull('recurring_event_id')->orWhere('recurring_event_id', '!=', $excludeEventId)))
            ->where(function ($q) use ($members, $userIds) {
                $q->whereHas('familyMembers', fn ($m) => $m->whereIn('family_members.id', $members->pluck('id')));
                if ($userIds !== []) {
                    $q->orWhereHas('attendees', fn ($a) => $a->whereIn('users.id', $userIds));
                }
            })
            ->where('starts_at', '<=', $to)
            ->where(fn ($q) => $q->where('ends_at', '>=', $from)->orWhereNotNull('rrule'))
            ->get();

        $masters = $events->filter(fn (Event $e) => $e->isRecurring());
        $rows = $events->reject(fn (Event $e) => $e->isRecurring())->map(fn (Event $e) => [
            'id' => $e->id, 'title' => $e->title, 'starts_at' => $e->starts_at, 'ends_at' => $e->ends_at, 'event' => $e,
        ])->all();

        foreach ($this->recurring->expandEventsForRange($masters, Carbon::instance($from)->subDay(), Carbon::instance($to), $timezone) as $occ) {
            $rows[] = [
                'id' => $occ['id'], 'title' => $occ['title'],
                'starts_at' => Carbon::parse($occ['starts_at']), 'ends_at' => Carbon::parse($occ['ends_at']),
                'event' => $masters->firstWhere('id', $occ['master_event_id']),
            ];
        }

        $out = [];
        foreach ($rows as $r) {
            if ($r['ends_at'] <= $from || $r['starts_at'] >= $to) {
                continue;
            }
            /** @var Event|null $event */
            $event = $r['event'];
            $tagged = $event?->familyMembers->pluck('id')->all() ?? [];
            $attending = $event?->attendees->pluck('id')->all() ?? [];
            $people = $members->filter(fn (FamilyMember $m) => in_array($m->id, $tagged, true) || ($m->linked_user_id && in_array($m->linked_user_id, $attending, true)))
                ->map(fn (FamilyMember $m) => $m->nickname ?: $m->name)->values()->all();
            if ($people === []) {
                continue;
            }
            $out[] = ['id' => $r['id'], 'title' => $r['title'], 'starts_at' => $r['starts_at'], 'ends_at' => $r['ends_at'], 'people' => $people];
        }

        usort($out, fn ($a, $b) => $a['starts_at'] <=> $b['starts_at']);

        return $out;
    }

    /**
     * Open slots of $minutes when all the members are free, scanning whole local days between the
     * given hours. One suggestion per gap (the earliest, on a quarter hour), never in the past.
     *
     * @param  list<int>  $memberIds
     * @return list<array{starts_at: string, ends_at: string}>
     */
    public function freeSlots(int $ownerId, array $memberIds, CarbonInterface $fromLocal, int $days, int $minutes, int $dayStartHour, int $dayEndHour, string $timezone, int $limit = 12): array
    {
        $rangeStart = $fromLocal->copy()->startOfDay();
        $rangeEnd = $rangeStart->copy()->addDays($days);
        $busy = $this->busy($ownerId, $memberIds, $rangeStart->copy()->utc(), $rangeEnd->copy()->utc(), null, $timezone);
        $now = Carbon::now($timezone);

        $slots = [];
        for ($d = 0; $d < $days && count($slots) < $limit; $d++) {
            $day = $rangeStart->copy()->addDays($d);
            $open = $day->copy()->setTime($dayStartHour, 0);
            $close = $day->copy()->setTime($dayEndHour, 0);
            $cursor = $open->copy()->max($now->copy()->ceilMinutes(15));

            $intervals = collect($busy)
                ->map(fn ($b) => [$b['starts_at']->copy()->setTimezone($timezone), $b['ends_at']->copy()->setTimezone($timezone)])
                ->filter(fn ($i) => $i[1] > $open && $i[0] < $close)
                ->sortBy(fn ($i) => $i[0]->timestamp)->values();

            $gaps = 0;
            foreach ($intervals as [$s, $e]) {
                if ($cursor->copy()->addMinutes($minutes) <= $s && $gaps < 2) {
                    $slots[] = $this->slot($cursor, $minutes);
                    $gaps++;
                }
                if ($e > $cursor) {
                    $cursor = $e->copy()->ceilMinutes(15);
                }
            }
            if ($gaps < 2 && $cursor->copy()->addMinutes($minutes) <= $close) {
                $slots[] = $this->slot($cursor, $minutes);
            }
        }

        return array_slice($slots, 0, $limit);
    }

    /** @return array{starts_at: string, ends_at: string} */
    private function slot(CarbonInterface $start, int $minutes): array
    {
        return ['starts_at' => $start->toIso8601String(), 'ends_at' => $start->copy()->addMinutes($minutes)->toIso8601String()];
    }
}
