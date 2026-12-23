<?php

namespace App\Services;

use App\Models\Event;
use App\Models\GoogleCalendarConnection;
use App\Support\RichText;
use Carbon\Carbon;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Two-way sync between the family calendar and one Google calendar.
 *
 * Pull first (Google → family, incremental with a sync token), then push (family → Google). Where both sides
 * changed the same event since the last sync, the FAMILY copy wins: a local event with changes not yet pushed is
 * left alone by the pull and then overwrites Google. Echoes are avoided with the stored etag and by stamping
 * `google_synced_at` without touching `updated_at`.
 *
 * A single moved/edited occurrence ("this one only") travels both ways: Google's modified instance becomes a local
 * one-off exception event (+ an exception date on the series); a local exception event is pushed to Google as its own
 * event next to the series' EXDATE. Instances are applied after their series, so a batch can arrive in any order.
 *
 * Not synced (on purpose): birthdays, pet and subscription events, holidays.
 */
class GoogleCalendarSync
{
    private const PAST_DAYS = 60;

    private const PUSH_BATCH = 100;

    private const NOT_PUSHED_SOURCES = ['subscription', 'pet'];

    public function __construct(private GoogleCalendarClient $google) {}

    /** @return array{pulled: int, removed: int, pushed: int, deleted: int} */
    public function sync(GoogleCalendarConnection $c): array
    {
        $owner = $c->owner;
        $tz = $owner->timezone ?: 'UTC';
        $result = ['pulled' => 0, 'removed' => 0, 'pushed' => 0, 'deleted' => 0];

        try {
            try {
                $this->pull($c, $tz, $result);
            } catch (GoogleSyncExpired) {
                $c->forceFill(['sync_token' => null])->save();
                $this->pull($c, $tz, $result);
            }
            $this->push($c, $tz, $result);
            $c->forceFill(['last_synced_at' => now(), 'last_error' => null])->save();
        } catch (\Throwable $e) {
            $message = $e instanceof RequestException
                ? 'Google said no ('.$e->response->status().'). Try again later.'
                : mb_substr($e->getMessage() ?: 'Sync failed.', 0, 250);
            $c->forceFill(['last_error' => $message])->save();
            report($e);

            throw $e;
        } finally {
            Cache::increment("calendar:v:{$c->user_id}") ?: Cache::forever("calendar:v:{$c->user_id}", 1);
        }

        return $result;
    }

    // ── Google → family ──────────────────────────────────────────────────────

    private function pull(GoogleCalendarConnection $c, string $tz, array &$result): void
    {
        $query = ['singleEvents' => 'false', 'showDeleted' => 'true', 'maxResults' => 250];
        if ($c->sync_token) {
            $query['syncToken'] = $c->sync_token;
        } else {
            $query['timeMin'] = now()->subDays(self::PAST_DAYS)->toIso8601String();
        }

        $items = [];
        $next = null;
        $pageToken = null;
        do {
            $res = $this->google->listEvents($c, $query + ($pageToken ? ['pageToken' => $pageToken] : []));
            array_push($items, ...($res['items'] ?? []));
            $pageToken = $res['nextPageToken'] ?? null;
            $next = $res['nextSyncToken'] ?? $next;
        } while ($pageToken);

        DB::transaction(function () use ($c, $items, $tz, &$result) {
            // Series first, then their modified instances (the series must exist to hang them on).
            foreach ([false, true] as $instances) {
                foreach ($items as $item) {
                    if (isset($item['recurringEventId']) === $instances) {
                        $this->applyItem($c, $item, $tz, $result);
                    }
                }
            }
        });

        if ($next) {
            $c->forceFill(['sync_token' => $next])->save();
        }
    }

    private function applyItem(GoogleCalendarConnection $c, array $item, string $tz, array &$result): void
    {
        $id = $item['id'] ?? null;
        if (! $id) {
            return;
        }
        if (isset($item['recurringEventId'])) {
            $this->applyInstance($c, $item, $tz, $result);

            return;
        }

        $local = Event::where('user_id', $c->user_id)->where('google_event_id', $id)->first();

        if (($item['status'] ?? '') === 'cancelled') {
            if ($local) {
                // A query delete, so the model hook does not queue a deletion back to Google.
                Event::whereKey($local->id)->delete();
                $result['removed']++;
            }

            return;
        }

        if ($local) {
            $pendingHere = $local->google_synced_at === null || $local->updated_at->gt($local->google_synced_at);
            if ($pendingHere || ($item['etag'] ?? null) === $local->google_etag) {
                return; // family copy wins / nothing new
            }
        }

        $data = $this->fromGoogle($item, $tz);
        if (! $data) {
            return;
        }
        // Google doesn't list edited or cancelled single days in the series' EXDATE (they come as instances), so keep
        // the exception days we already hold for this series; a day only ever gets added to them, never put back.
        if ($local && $data['rrule']) {
            $data['recurrence_exceptions'] = array_unique(array_merge($data['recurrence_exceptions'] ?? [], $local->recurrence_exceptions ?? [])) ?: null;
        }

        $now = now();
        if (! $local) {
            if (! $data['rrule'] && Carbon::parse($data['ends_at'])->lt($now->copy()->subDays(self::PAST_DAYS))) {
                return;
            }
            $local = new Event($data);
            $local->user_id = $c->user_id;
            $local->source = 'google';
            $local->google_event_id = $id;
        } else {
            $local->fill($data);
        }
        $local->google_etag = $item['etag'] ?? null;
        $local->google_synced_at = $now;
        $local->updated_at = $now;
        $local->save();
        $result['pulled']++;
    }

    /**
     * One edited (or cancelled) occurrence of a series we already have. Becomes an exception date on the series plus,
     * unless it was cancelled, a one-off event — the same shape "this one only" produces in the app.
     *
     * @param  array<string, mixed>  $item
     * @param  array<string, int>  $result
     */
    private function applyInstance(GoogleCalendarConnection $c, array $item, string $tz, array &$result): void
    {
        $master = Event::where('user_id', $c->user_id)->where('google_event_id', $item['recurringEventId'])->whereNotNull('rrule')->first();
        $orig = $item['originalStartTime'] ?? [];
        try {
            $originalStart = isset($orig['dateTime'])
                ? Carbon::parse($orig['dateTime'])->utc()
                : (isset($orig['date']) ? Carbon::parse($orig['date'], $tz)->startOfDay()->utc() : null);
        } catch (\Throwable) {
            $originalStart = null;
        }
        if (! $master || ! $originalStart) {
            return;
        }

        $local = Event::where('user_id', $c->user_id)->where('google_event_id', $item['id'])->first();

        // The day is off the series either way. A query update, so the series isn't marked "changed here" and pushed back.
        $exceptions = $master->recurrence_exceptions ?? [];
        $iso = $originalStart->toIso8601String();
        if (! in_array($iso, $exceptions, true)) {
            $exceptions[] = $iso;
            Event::whereKey($master->id)->update(['recurrence_exceptions' => json_encode($exceptions)]);
        }

        if (($item['status'] ?? '') === 'cancelled') {
            if ($local) {
                Event::whereKey($local->id)->delete();
                $result['removed']++;
            }

            return;
        }

        if ($local && ($local->google_synced_at === null || $local->updated_at->gt($local->google_synced_at) || ($item['etag'] ?? null) === $local->google_etag)) {
            return; // family copy wins / nothing new
        }

        $data = $this->fromGoogle($item, $tz);
        if (! $data) {
            return;
        }
        $now = now();
        if (! $local) {
            $local = new Event($data);
            $local->user_id = $c->user_id;
            $local->source = 'google';
            $local->google_event_id = $item['id'];
        } else {
            $local->fill($data);
        }
        $local->rrule = null;
        $local->recurrence_exceptions = null;
        $local->recurring_event_id = $master->id;
        $local->original_start = $originalStart;
        $local->google_etag = $item['etag'] ?? null;
        $local->google_synced_at = $now;
        $local->updated_at = $now;
        $local->save();
        $result['pulled']++;
    }

    /** @return array<string, mixed>|null */
    private function fromGoogle(array $item, string $tz): ?array
    {
        $start = $item['start'] ?? [];
        $end = $item['end'] ?? [];

        if (isset($start['date'])) {
            $allDay = true;
            $starts = Carbon::parse($start['date'], $tz)->startOfDay()->utc();
            $ends = isset($end['date'])
                ? Carbon::parse($end['date'], $tz)->subDay()->endOfDay()->utc()
                : $starts->copy()->setTimezone($tz)->endOfDay()->utc();
        } elseif (isset($start['dateTime'])) {
            $allDay = false;
            $starts = Carbon::parse($start['dateTime'])->utc();
            $ends = isset($end['dateTime']) ? Carbon::parse($end['dateTime'])->utc() : $starts->copy();
        } else {
            return null;
        }
        if ($ends->lt($starts)) {
            $ends = $starts->copy();
        }

        $rrule = null;
        $exceptions = [];
        foreach ($item['recurrence'] ?? [] as $line) {
            if (preg_match('/^RRULE:(.+)$/i', $line, $m) && $rrule === null) {
                $rrule = trim($m[1]);
            } elseif (preg_match('/^EXDATE(?:;([^:]*))?:(.+)$/i', $line, $m)) {
                $lineTz = preg_match('/TZID=([^;]+)/i', $m[1], $t) && in_array($t[1], timezone_identifiers_list(), true) ? $t[1] : $tz;
                foreach (explode(',', $m[2]) as $v) {
                    $v = trim($v);
                    try {
                        $exceptions[] = (strlen($v) === 8
                            ? Carbon::createFromFormat('Ymd', $v, $lineTz)->startOfDay()
                            : Carbon::createFromFormat(str_ends_with($v, 'Z') ? 'Ymd\THis\Z' : 'Ymd\THis', $v, str_ends_with($v, 'Z') ? 'UTC' : $lineTz)
                        )->utc()->toIso8601String();
                    } catch (\Throwable) {
                    }
                }
            }
        }

        return [
            'title' => mb_substr(trim((string) ($item['summary'] ?? '')) ?: 'Event', 0, 255),
            'description' => ($d = trim((string) ($item['description'] ?? ''))) !== '' ? mb_substr($d, 0, 15000) : null,
            'starts_at' => $starts->toDateTimeString(),
            'ends_at' => $ends->toDateTimeString(),
            'is_all_day' => $allDay,
            'rrule' => $rrule,
            'recurrence_exceptions' => $rrule && $exceptions ? array_values(array_unique($exceptions)) : null,
        ];
    }

    // ── family → Google ──────────────────────────────────────────────────────

    private function push(GoogleCalendarConnection $c, string $tz, array &$result): void
    {
        $tombs = DB::table('google_calendar_deletions')->where('user_id', $c->user_id)->get();
        foreach ($tombs as $t) {
            $this->google->delete($c, $t->google_event_id);
            DB::table('google_calendar_deletions')->where('id', $t->id)->delete();
            $result['deleted']++;
        }

        $events = Event::where('user_id', $c->user_id)
            ->whereNull('family_member_id')
            ->where(fn ($q) => $q->whereNull('source')->orWhereNotIn('source', self::NOT_PUSHED_SOURCES))
            ->where(fn ($q) => $q->whereNotNull('rrule')->orWhere('ends_at', '>=', now()->subDays(self::PAST_DAYS)))
            ->where(fn ($q) => $q->whereNull('google_synced_at')->orWhereColumn('updated_at', '>', 'google_synced_at'))
            ->orderBy('id')
            ->limit(self::PUSH_BATCH)
            ->get();

        foreach ($events as $event) {
            $body = $this->toGoogle($event, $tz);
            if ($event->google_event_id) {
                try {
                    $res = $this->google->patch($c, $event->google_event_id, $body + (isset($body['recurrence']) || $event->recurring_event_id ? [] : ['recurrence' => null]));
                } catch (RequestException $e) {
                    if ($e->response->status() !== 404) {
                        throw $e;
                    }
                    $res = $this->google->insert($c, $body); // it vanished on Google's side; put it back
                }
            } else {
                $res = $this->google->insert($c, $body);
            }

            $event->timestamps = false;
            $event->forceFill([
                'google_event_id' => $res['id'] ?? $event->google_event_id,
                'google_etag' => $res['etag'] ?? null,
                'google_synced_at' => now(),
            ])->saveQuietly();
            $event->timestamps = true;
            $result['pushed']++;
        }
    }

    /** @return array<string, mixed> */
    private function toGoogle(Event $e, string $tz): array
    {
        $startsLocal = Carbon::instance($e->starts_at)->setTimezone($tz);
        $endsLocal = Carbon::instance($e->ends_at)->setTimezone($tz);

        $body = [
            'summary' => $e->title,
            'description' => $e->description ? RichText::text($e->description) : '',
        ];

        if ($e->is_all_day) {
            $body['start'] = ['date' => $startsLocal->format('Y-m-d')];
            $body['end'] = ['date' => $endsLocal->copy()->addDay()->startOfDay()->format('Y-m-d')];
        } else {
            $body['start'] = ['dateTime' => $startsLocal->format('Y-m-d\TH:i:sP'), 'timeZone' => $tz];
            $body['end'] = ['dateTime' => $endsLocal->format('Y-m-d\TH:i:sP'), 'timeZone' => $tz];
        }

        if ($e->isRecurring()) {
            $lines = ['RRULE:'.preg_replace('/^RRULE:/i', '', $e->rrule)];
            foreach ($e->recurrence_exceptions ?? [] as $ex) {
                $at = Carbon::parse($ex)->setTimezone($tz);
                $lines[] = $e->is_all_day
                    ? 'EXDATE;VALUE=DATE:'.$at->format('Ymd')
                    : "EXDATE;TZID={$tz}:".$at->format('Ymd\THis');
            }
            $body['recurrence'] = $lines;
        }

        return $body;
    }
}
