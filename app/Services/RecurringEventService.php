<?php

namespace App\Services;

use App\Models\Event;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Recurr\Rule;
use Recurr\Transformer\ArrayTransformer;
use Recurr\Transformer\Constraint\BetweenConstraint;

class RecurringEventService
{
    private const MAX_OCCURRENCES = 366;

    /**
     * Expand recurring master events into virtual occurrences for a date range.
     */
    public function expandEventsForRange(Collection $masters, Carbon $rangeStart, Carbon $rangeEnd, string $timezone): array
    {
        $occurrences = [];
        $transformer = new ArrayTransformer;

        foreach ($masters as $master) {
            if (! $master->isRecurring()) {
                continue;
            }

            $exceptions = array_flip($master->recurrence_exceptions ?? []);
            $duration = $master->getDuration();

            try {
                $dtStart = $master->starts_at->copy()->setTimezone($timezone);
                $localFrom = $rangeStart->copy()->setTimezone($timezone);
                $localTo = $rangeEnd->copy()->setTimezone($timezone);

                // Plain daily/weekly rules (the vast majority) are expanded directly; Recurr costs 20-30 ms per series.
                $starts = $this->simpleStarts($master->rrule, $dtStart, $localFrom, $localTo);
                if ($starts === null) {
                    $rule = new Rule($master->rrule, $this->fastForward($master->rrule, $dtStart, $localFrom));
                    $constraint = new BetweenConstraint($localFrom, $localTo, true);
                    $starts = array_map(
                        fn ($r) => Carbon::instance($r->getStart())->setTimezone('UTC'),
                        $transformer->transform($rule, $constraint, self::MAX_OCCURRENCES)->toArray(),
                    );
                }

                foreach ($starts as $occStart) {
                    $occStartStr = $occStart->toIso8601String();

                    // Skip excluded dates
                    if (isset($exceptions[$occStartStr])) {
                        continue;
                    }

                    $occEnd = $occStart->copy()->addSeconds($duration);

                    $occurrences[] = [
                        'id' => $master->id.'__'.$occStart->toIso8601String(),
                        'user_id' => $master->user_id,
                        'title' => $master->title,
                        'description' => $master->description,
                        'starts_at' => $occStart->toIso8601String(),
                        'ends_at' => $occEnd->toIso8601String(),
                        'is_all_day' => $master->is_all_day,
                        'rrule' => $master->rrule,
                        'source' => $master->source,
                        'event_type_id' => $master->event_type_id,
                        'reminder_minutes' => $master->reminder_minutes,
                        'event_type' => $master->relationLoaded('eventType') ? $master->eventType : null,
                        'calendar_subscription' => $master->relationLoaded('calendarSubscription') ? $master->calendarSubscription : null,
                        'is_occurrence' => true,
                        'is_exception' => false,
                        'master_event_id' => $master->id,
                        'occurrence_start' => $occStart->toIso8601String(),
                        'created_at' => $master->created_at,
                        'updated_at' => $master->updated_at,
                        'owner' => $master->relationLoaded('owner') ? $master->owner : null,
                        'attendees' => $master->relationLoaded('attendees') ? $master->attendees : [],
                        'family_members' => $master->relationLoaded('familyMembers') ? $master->familyMembers : [],
                    ];
                }
            } catch (\Exception $e) {
                // Skip malformed RRULE
                continue;
            }
        }

        return $occurrences;
    }

    private const WEEKDAYS = ['MO' => 0, 'TU' => 1, 'WE' => 2, 'TH' => 3, 'FR' => 4, 'SA' => 5, 'SU' => 6];

    /**
     * Occurrence starts (UTC) for plain rules — DAILY/WEEKLY (INTERVAL, BYDAY, UNTIL), MONTHLY (INTERVAL, one
     * BYMONTHDAY, UNTIL) and bare YEARLY — or null when the rule needs Recurr (COUNT, BYSETPOS, WKST, …).
     * Wall-clock time is kept across DST changes; days a month doesn't have (31st, Feb 29) are skipped.
     *
     * @return list<Carbon>|null
     */
    private function simpleStarts(string $rrule, \Carbon\CarbonInterface $dtStart, \Carbon\CarbonInterface $from, \Carbon\CarbonInterface $to): ?array
    {
        $parts = [];
        foreach (explode(';', trim($rrule)) as $kv) {
            if (! str_contains($kv, '=')) {
                return null;
            }
            [$k, $v] = explode('=', $kv, 2);
            $parts[strtoupper($k)] = strtoupper($v);
        }
        $freq = $parts['FREQ'] ?? null;
        $allowed = ['FREQ', 'INTERVAL', 'UNTIL'];
        if ($freq === 'WEEKLY') {
            $allowed[] = 'BYDAY';
        } elseif ($freq === 'MONTHLY') {
            $allowed[] = 'BYMONTHDAY';
        } elseif (! in_array($freq, ['DAILY', 'YEARLY'], true)) {
            return null;
        }
        if (array_diff_key($parts, array_flip($allowed)) !== []) {
            return null;
        }
        $interval = 1;
        if (isset($parts['INTERVAL'])) {
            if (! ctype_digit($parts['INTERVAL']) || (int) $parts['INTERVAL'] < 1) {
                return null;
            }
            $interval = (int) $parts['INTERVAL'];
        }
        $weekdays = [(int) $dtStart->format('N') - 1]; // no BYDAY: the start's weekday
        if (isset($parts['BYDAY'])) {
            $weekdays = [];
            foreach (explode(',', $parts['BYDAY']) as $d) {
                if (! isset(self::WEEKDAYS[$d])) {
                    return null;
                }
                $weekdays[] = self::WEEKDAYS[$d];
            }
            sort($weekdays);
        }
        $monthDay = (int) $dtStart->format('j');
        if (isset($parts['BYMONTHDAY'])) {
            if (! preg_match('/^\d{1,2}$/', $parts['BYMONTHDAY']) || (int) $parts['BYMONTHDAY'] < 1 || (int) $parts['BYMONTHDAY'] > 31) {
                return null;
            }
            $monthDay = (int) $parts['BYMONTHDAY'];
        }
        $until = null;
        if (isset($parts['UNTIL'])) {
            $until = \DateTimeImmutable::createFromFormat('Ymd\THis\Z', $parts['UNTIL'], new \DateTimeZone('UTC'))
                ?: \DateTimeImmutable::createFromFormat('!Ymd', $parts['UNTIL'], new \DateTimeZone('UTC'));
            if (! $until) {
                return null;
            }
            $until = Carbon::instance($until);
        }

        $tz = $dtStart->getTimezone();
        $startDay = Carbon::instance($dtStart)->startOfDay();
        $localFrom = Carbon::instance($from)->setTimezone($tz)->startOfDay();
        $h = (int) $dtStart->format('G');
        $i = (int) $dtStart->format('i');
        $sec = (int) $dtStart->format('s');
        $out = [];
        // Returns false once we're past the range or UNTIL (occurrences arrive in order).
        $emit = function (Carbon $day) use (&$out, $dtStart, $from, $to, $until, $h, $i, $sec): bool {
            $at = $day->copy()->setTime($h, $i, $sec);
            if ($at->gt($to)) {
                return false;
            }
            if ($at->lt($dtStart)) {
                return true;
            }
            if ($until && $at->gt($until)) {
                return false;
            }
            if ($at->gte($from)) {
                $out[] = $at->copy()->setTimezone('UTC');
            }

            return true;
        };

        $cap = self::MAX_OCCURRENCES * 2;
        if ($freq === 'MONTHLY' || $freq === 'YEARLY') {
            $step = $interval * ($freq === 'YEARLY' ? 12 : 1); // in months
            $startIdx = (int) $startDay->format('Y') * 12 + (int) $startDay->format('n') - 1;
            $fromIdx = (int) $localFrom->format('Y') * 12 + (int) $localFrom->format('n') - 1;
            $first = max(0, intdiv($fromIdx - $startIdx, $step) - 1);
            for ($n = $first; $n < $first + $cap; $n++) {
                $idx = $startIdx + $n * $step;
                $y = intdiv($idx, 12);
                $m = $idx % 12 + 1;
                if (Carbon::create($y, $m, 1, 0, 0, 0, $tz)->gt($to)) {
                    break;
                }
                // Yearly keeps the start's month and day; monthly uses BYMONTHDAY or the start's day.
                $d = $monthDay;
                if ($d > cal_days_in_month(CAL_GREGORIAN, $m, $y)) {
                    continue;
                }
                if (! $emit(Carbon::create($y, $m, $d, 0, 0, 0, $tz))) {
                    break;
                }
            }

            return $out;
        }

        $weekly = $freq === 'WEEKLY';
        $step = $interval * ($weekly ? 7 : 1); // in days
        $first = max(0, intdiv((int) $startDay->diffInDays($localFrom, false), $step) - 1);
        // Weeks are Monday-based (Recurr's default WKST); anchor on the Monday of the start's week.
        $anchor = $weekly ? $startDay->copy()->subDays((int) $dtStart->format('N') - 1) : $startDay;
        for ($n = $first; $n < $first + $cap; $n++) {
            $base = $anchor->copy()->addDays($n * $step);
            if ($base->gt($to)) {
                break;
            }
            foreach ($weekly ? $weekdays : [0] as $d) {
                if (! $emit($base->copy()->addDays($d))) {
                    return $out;
                }
            }
        }

        return $out;
    }

    /**
     * Recurr generates every occurrence from DTSTART, so an old daily/weekly series pays for its whole history on
     * each request, and stops at its occurrence cap before reaching today (a daily event older than ~2 years vanished).
     * Moving DTSTART forward by a whole number of intervals keeps the pattern's phase, so the occurrences are
     * identical but we start just before the range. COUNT rules depend on the original start and are left alone;
     * monthly/yearly rules take few steps to get there.
     */
    private function fastForward(string $rrule, \Carbon\CarbonInterface $dtStart, \Carbon\CarbonInterface $rangeStart): \Carbon\CarbonInterface
    {
        if (! preg_match('/FREQ=(DAILY|WEEKLY)/', $rrule, $f) || preg_match('/(^|;)COUNT=/', $rrule)) {
            return $dtStart;
        }
        $interval = preg_match('/INTERVAL=(\d+)/', $rrule, $i) ? max(1, (int) $i[1]) : 1;
        $stepDays = $interval * ($f[1] === 'WEEKLY' ? 7 : 1);

        $days = (int) $dtStart->copy()->startOfDay()->diffInDays($rangeStart->copy()->startOfDay(), false);
        $steps = intdiv($days, $stepDays) - 1; // one step of margin before the range
        if ($steps < 1) {
            return $dtStart;
        }

        // addDays keeps the local wall-clock time, so DST changes don't move the series.
        return $dtStart->copy()->addDays($steps * $stepDays);
    }

    /**
     * Edit a single occurrence: create an exception instance.
     */
    public function editSingleOccurrence(Event $master, string $occurrenceStart, array $data): Event
    {
        $occDate = Carbon::parse($occurrenceStart);

        // Add to master's exclusion list
        $exceptions = $master->recurrence_exceptions ?? [];
        $exceptions[] = $occDate->toIso8601String();
        $master->update(['recurrence_exceptions' => array_values(array_unique($exceptions))]);

        // Create exception instance
        $exception = $master->replicate(['rrule', 'recurrence_exceptions']);
        $exception->fill($data);
        $exception->recurring_event_id = $master->id;
        $exception->original_start = $occDate;
        $exception->rrule = null;
        $exception->recurrence_exceptions = null;
        $exception->save();

        // Sync relationships from master if not provided
        $exception->attendees()->sync($master->attendees->pluck('id'));
        $exception->familyMembers()->sync($master->familyMembers->pluck('id'));

        $exception->load(['owner:id,name,email', 'attendees:id,name,email', 'familyMembers:id,name,nickname,color']);

        return $exception;
    }

    /**
     * Edit this and all future occurrences: split the series.
     */
    public function editThisAndFuture(Event $master, string $occurrenceStart, array $data, string $timezone): Event
    {
        $splitDate = Carbon::parse($occurrenceStart);

        // Add UNTIL to existing master's RRULE (day before split)
        $untilDate = $splitDate->copy()->subDay();
        $this->addUntilToRRule($master, $untilDate, $timezone);

        // Delete future exception instances
        $master->exceptions()
            ->where('original_start', '>=', $splitDate)
            ->delete();

        // Create new master from split date
        $newMaster = $master->replicate(['recurrence_exceptions']);
        $newMaster->fill($data);
        $newMaster->recurring_event_id = null;
        $newMaster->original_start = null;
        $newMaster->recurrence_exceptions = null;

        // If the data includes rrule, use that; otherwise use the master's rrule without UNTIL
        if (! isset($data['rrule'])) {
            $newMaster->rrule = $this->removeUntilFromRRule($master->getOriginal('rrule') ?? $master->rrule);
        }

        $newMaster->save();

        // Copy relationships
        $newMaster->attendees()->sync($master->attendees->pluck('id'));
        $newMaster->familyMembers()->sync($master->familyMembers->pluck('id'));

        $newMaster->load(['owner:id,name,email', 'attendees:id,name,email', 'familyMembers:id,name,nickname,color']);

        return $newMaster;
    }

    /**
     * Delete a single occurrence.
     */
    public function deleteSingleOccurrence(Event $master, string $occurrenceStart): void
    {
        $occDate = Carbon::parse($occurrenceStart);

        // Add to master's exclusion list
        $exceptions = $master->recurrence_exceptions ?? [];
        $exceptions[] = $occDate->toIso8601String();
        $master->update(['recurrence_exceptions' => array_values(array_unique($exceptions))]);

        // Delete any exception instance for this date
        $master->exceptions()
            ->where('original_start', $occDate)
            ->delete();
    }

    /**
     * Delete this and all future occurrences.
     */
    public function deleteThisAndFuture(Event $master, string $occurrenceStart, string $timezone): void
    {
        $splitDate = Carbon::parse($occurrenceStart);

        // If the split date is the same as the master's start, delete the entire series
        if ($splitDate->equalTo($master->starts_at)) {
            $master->delete();

            return;
        }

        // Add UNTIL to master's RRULE (day before split)
        $untilDate = $splitDate->copy()->subDay();
        $this->addUntilToRRule($master, $untilDate, $timezone);

        // Delete future exception instances
        $master->exceptions()
            ->where('original_start', '>=', $splitDate)
            ->delete();
    }

    /**
     * Add UNTIL clause to an RRULE string.
     */
    private function addUntilToRRule(Event $master, Carbon $untilDate, string $timezone): void
    {
        $rrule = $master->rrule;

        // Remove existing UNTIL or COUNT
        $rrule = preg_replace('/;?(UNTIL|COUNT)=[^;]*/', '', $rrule);

        // Add new UNTIL in UTC
        $untilUtc = $untilDate->copy()->endOfDay()->setTimezone('UTC');
        $rrule .= ';UNTIL='.$untilUtc->format('Ymd\THis\Z');

        $master->update(['rrule' => $rrule]);
    }

    /**
     * Remove UNTIL clause from an RRULE string.
     */
    private function removeUntilFromRRule(string $rrule): string
    {
        return preg_replace('/;?(UNTIL|COUNT)=[^;]*/', '', $rrule);
    }
}
