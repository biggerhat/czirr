<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * A small, forgiving iCalendar (RFC 5545) reader for subscribed feeds: VEVENTs only, with SUMMARY,
 * DESCRIPTION, DTSTART/DTEND/DURATION, RRULE, EXDATE and RECURRENCE-ID. Everything is returned in UTC;
 * floating times and unknown TZIDs (e.g. Windows names) fall back to the given default timezone.
 */
class IcsParser
{
    public const MAX_EVENTS = 5000;

    /**
     * @return list<array{uid: string, title: string, description: ?string, starts_at: Carbon, ends_at: Carbon, is_all_day: bool, rrule: ?string, exdates: list<string>, recurrence_id: ?Carbon}>
     */
    public static function parse(string $ics, string $defaultTz = 'UTC'): array
    {
        $events = [];
        $current = null;

        foreach (self::lines($ics) as $line) {
            $upper = strtoupper($line);
            if ($upper === 'BEGIN:VEVENT') {
                $current = [];

                continue;
            }
            if ($upper === 'END:VEVENT') {
                if ($current !== null && ($event = self::build($current, $defaultTz))) {
                    $events[] = $event;
                    if (count($events) >= self::MAX_EVENTS) {
                        break;
                    }
                }
                $current = null;

                continue;
            }
            if ($current === null || ! str_contains($line, ':')) {
                continue;
            }

            [$left, $value] = explode(':', $line, 2);
            $parts = explode(';', $left);
            $name = strtoupper(array_shift($parts));
            $params = [];
            foreach ($parts as $p) {
                if (str_contains($p, '=')) {
                    [$k, $v] = explode('=', $p, 2);
                    $params[strtoupper($k)] = trim($v, '"');
                }
            }
            $current[$name][] = ['params' => $params, 'value' => $value];
        }

        return $events;
    }

    /** @return list<string> unfolded content lines */
    private static function lines(string $ics): array
    {
        $ics = str_replace(["\r\n", "\r"], "\n", $ics);
        $ics = preg_replace("/\n[ \t]/", '', $ics);

        return array_values(array_filter(array_map('rtrim', explode("\n", $ics)), fn ($l) => $l !== ''));
    }

    private static function build(array $p, string $defaultTz): ?array
    {
        $status = strtoupper($p['STATUS'][0]['value'] ?? '');
        if ($status === 'CANCELLED' || ! isset($p['DTSTART'][0], $p['UID'][0])) {
            return null;
        }

        $start = self::date($p['DTSTART'][0], $defaultTz);
        if (! $start) {
            return null;
        }
        [$startAt, $allDay] = $start;

        $endAt = null;
        if (isset($p['DTEND'][0]) && ($end = self::date($p['DTEND'][0], $defaultTz))) {
            $endAt = $end[0];
            if ($allDay) {
                // DTEND is exclusive for dates: the event covers through the end of the previous day.
                $endAt = $endAt->copy()->setTimezone($defaultTz)->subDay()->endOfDay()->utc();
            }
        } elseif (isset($p['DURATION'][0]['value'])) {
            try {
                $endAt = $startAt->copy()->add(new \DateInterval(strtoupper($p['DURATION'][0]['value'])));
                if ($allDay) {
                    $endAt = $endAt->copy()->setTimezone($defaultTz)->subDay()->endOfDay()->utc();
                }
            } catch (\Throwable) {
            }
        }
        if (! $endAt || $endAt->lt($startAt)) {
            $endAt = $allDay ? $startAt->copy()->setTimezone($defaultTz)->endOfDay()->utc() : $startAt->copy();
        }

        $exdates = [];
        foreach ($p['EXDATE'] ?? [] as $row) {
            foreach (explode(',', $row['value']) as $one) {
                if ($d = self::date(['params' => $row['params'], 'value' => $one], $defaultTz)) {
                    $exdates[] = $d[0]->toIso8601String();
                }
            }
        }

        $recurrenceId = isset($p['RECURRENCE-ID'][0]) ? (self::date($p['RECURRENCE-ID'][0], $defaultTz)[0] ?? null) : null;
        $rrule = isset($p['RRULE'][0]['value']) ? preg_replace('/^RRULE:/i', '', $p['RRULE'][0]['value']) : null;

        return [
            'uid' => mb_substr($p['UID'][0]['value'], 0, 250),
            'title' => mb_substr(self::text($p['SUMMARY'][0]['value'] ?? '') ?: 'Event', 0, 255),
            'description' => ($d = self::text($p['DESCRIPTION'][0]['value'] ?? '')) !== '' ? mb_substr($d, 0, 5000) : null,
            'starts_at' => $startAt,
            'ends_at' => $endAt,
            'is_all_day' => $allDay,
            'rrule' => $rrule,
            'exdates' => $exdates,
            'recurrence_id' => $recurrenceId,
        ];
    }

    /** @return array{0: Carbon, 1: bool}|null UTC instant and whether it was a date-only value */
    private static function date(array $row, string $defaultTz): ?array
    {
        $value = trim($row['value']);
        $tzName = $row['params']['TZID'] ?? null;
        $tz = $tzName && in_array($tzName, timezone_identifiers_list(), true) ? $tzName : $defaultTz;

        try {
            if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $m)) {
                return [Carbon::create((int) $m[1], (int) $m[2], (int) $m[3], 0, 0, 0, $tz)->utc(), true];
            }
            if (preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})(Z?)$/i', $value, $m)) {
                $zone = $m[7] !== '' ? 'UTC' : $tz;

                return [Carbon::create((int) $m[1], (int) $m[2], (int) $m[3], (int) $m[4], (int) $m[5], (int) $m[6], $zone)->utc(), false];
            }
        } catch (\Throwable) {
        }

        return null;
    }

    private static function text(string $v): string
    {
        return trim(str_replace(['\\n', '\\N', '\\,', '\\;', '\\\\'], ["\n", "\n", ',', ';', '\\'], $v));
    }
}
