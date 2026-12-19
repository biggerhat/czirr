<?php

namespace App\Services;

use App\Models\Event;
use App\Models\User;
use App\Notifications\PushAlert;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

/**
 * Sends "starts soon" alerts for events that have a reminder set.
 *
 * Timed events fire `reminder_minutes` before the start. All-day events (birthdays…)
 * fire at 9:00 in each person's own timezone, `reminder_minutes / 1440` days ahead.
 * The scheduler runs every few minutes, so anything that came due in the last
 * {@see self::GRACE_MINUTES} minutes fires, once (guarded by the cache).
 */
class EventReminderService
{
    public const GRACE_MINUTES = 20;

    /** Longest reminder (14 days) plus slack. */
    private const LOOKAHEAD_DAYS = 16;

    public function __construct(private RecurringEventService $recurring) {}

    public function run(?CarbonInterface $now = null): int
    {
        $now = Carbon::instance($now ?? now())->utc();
        $from = $now->copy()->subDay();
        $to = $now->copy()->addDays(self::LOOKAHEAD_DAYS);
        $sent = 0;

        $events = Event::whereNotNull('reminder_minutes')
            ->where(fn ($q) => $q->whereNotNull('rrule')->orWhereBetween('starts_at', [$from, $to]))
            ->with(['owner', 'attendees', 'familyMembers.linkedUser'])
            ->get();

        foreach ($events as $event) {
            foreach ($this->occurrences($event, $from, $to) as $start) {
                foreach ($this->recipients($event) as $user) {
                    $fire = $this->fireTime($event, $start, $user);
                    if ($fire->lte($now) && $fire->gt($now->copy()->subMinutes(self::GRACE_MINUTES))) {
                        $key = "event-reminder:{$event->id}:{$start->timestamp}:{$user->id}";
                        if (Cache::add($key, 1, now()->addDays(3))) {
                            $this->notify($event, $start, $user);
                            $sent++;
                        }
                    }
                }
            }
        }

        return $sent;
    }

    /** @return list<Carbon> UTC start times to consider. */
    private function occurrences(Event $event, Carbon $from, Carbon $to): array
    {
        if (! $event->isRecurring()) {
            $start = Carbon::instance($event->starts_at)->utc();

            return $start >= $from && $start <= $to ? [$start] : [];
        }

        $tz = $event->owner?->timezone ?: 'UTC';

        return array_map(
            fn (array $o) => Carbon::parse($o['starts_at'])->utc(),
            $this->recurring->expandEventsForRange(collect([$event]), $from, $to, $tz),
        );
    }

    /** @return \Illuminate\Support\Collection<int, User> */
    private function recipients(Event $event)
    {
        $users = collect([$event->owner])
            ->merge($event->attendees)
            ->merge($event->familyMembers->pluck('linkedUser'))
            ->filter()
            ->unique('id');

        return $users->filter(function (User $u) use ($event) {
            if (! $u->can('events.view')) {
                return false;
            }

            if ($event->source === 'pet') {
                return $u->can('pets.view');
            }

            return ! in_array($event->source, ['bill', 'income'], true) || $u->can('budgeting.view');
        });
    }

    private function fireTime(Event $event, Carbon $start, User $user): Carbon
    {
        $minutes = (int) $event->reminder_minutes;
        if (! $event->is_all_day) {
            return $start->copy()->subMinutes($minutes);
        }

        $day = $start->copy()->setTimezone($event->owner?->timezone ?: 'UTC');

        return Carbon::create($day->year, $day->month, $day->day, 9, 0, 0, $user->timezone ?: 'UTC')
            ->subDays(intdiv($minutes, 1440))
            ->utc();
    }

    private function notify(Event $event, Carbon $start, User $user): void
    {
        $tz = $user->timezone ?: 'UTC';
        $local = $start->copy()->setTimezone($event->is_all_day ? ($event->owner?->timezone ?: 'UTC') : $tz);

        if ($event->is_all_day) {
            $days = (int) $user->localNow()->startOfDay()->diffInDays($local->copy()->startOfDay(), false);
            $body = match (true) {
                $days <= 0 => 'Today',
                $days === 1 => 'Tomorrow',
                default => "In {$days} days · ".$local->format('D, M j'),
            };
        } else {
            $minutes = max(0, (int) $event->reminder_minutes);
            $lead = match (true) {
                $minutes === 0 => 'Starting now',
                $minutes < 60 => "In {$minutes} min",
                $minutes % 1440 === 0 => 'In '.($minutes / 1440).($minutes === 1440 ? ' day' : ' days'),
                $minutes % 60 === 0 => 'In '.($minutes / 60).($minutes === 60 ? ' hour' : ' hours'),
                default => "In {$minutes} min",
            };
            $body = "{$lead} · ".$local->format('g:i A');
        }

        $user->notify(new PushAlert(
            title: $event->title,
            body: $body,
            url: '/calendar?date='.$local->toDateString(),
            tag: "event-{$event->id}",
        ));
    }
}
