<?php

namespace App\Services;

use App\Models\CalendarSubscription;
use App\Models\Event;
use App\Support\IcsParser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Pulls a subscribed .ics feed into the family calendar. Events are stored as `source = 'subscription'`
 * rows keyed by the feed's UID, so a re-sync updates, adds and removes in place. The feed is the source of
 * truth: local edits are refused (EventController) and would be overwritten anyway.
 */
class CalendarSubscriptionSync
{
    /** One-off events older than this are not imported; repeating series always are. */
    private const KEEP_PAST_DAYS = 60;

    public function __construct(private SafeFetcher $fetcher) {}

    /** Turns webcal:// into https:// and validates the shape; the fetcher does the SSRF checks. */
    public static function normalizeUrl(string $url): string
    {
        $url = trim($url);
        $url = preg_replace('#^webcals?://#i', 'https://', $url);
        if (! preg_match('#^https?://#i', $url)) {
            throw new InvalidArgumentException('Enter a valid calendar link (https://… or webcal://…).');
        }

        return $url;
    }

    /** @return array{added: int, updated: int, removed: int} */
    public function sync(CalendarSubscription $sub): array
    {
        try {
            $body = $this->fetcher->fetchFeed($sub->url);
            if (! str_contains($body, 'BEGIN:VCALENDAR')) {
                throw new InvalidArgumentException('That link is not a calendar feed.');
            }

            $owner = $sub->owner;
            $result = $this->apply($sub, IcsParser::parse($body, $owner->timezone ?: 'UTC'));
            $sub->forceFill(['last_synced_at' => now(), 'last_error' => null])->save();

            return $result;
        } catch (\Throwable $e) {
            // Keep whatever was imported before; just record why this attempt failed.
            $sub->forceFill(['last_error' => mb_substr($e instanceof InvalidArgumentException ? $e->getMessage() : 'Could not read the feed.', 0, 250)])->save();

            throw $e;
        }
    }

    /** @return array{added: int, updated: int, removed: int} */
    private function apply(CalendarSubscription $sub, array $parsed): array
    {
        $cutoff = now()->subDays(self::KEEP_PAST_DAYS);

        // Overrides of one occurrence ("this one moved"): hide the original slot, keep the changed copy as its own event.
        $exdates = [];
        foreach ($parsed as $e) {
            if ($e['recurrence_id']) {
                $exdates[$e['uid']][] = $e['recurrence_id']->toIso8601String();
            }
        }

        $wanted = [];
        foreach ($parsed as $e) {
            $key = $e['recurrence_id'] ? $e['uid'].'#'.$e['recurrence_id']->toIso8601String() : $e['uid'];
            $rrule = $e['recurrence_id'] ? null : $e['rrule'];
            if (! $rrule && $e['ends_at']->lt($cutoff)) {
                continue;
            }

            $wanted[$key] = [
                'title' => $e['title'],
                'description' => $e['description'],
                'starts_at' => $e['starts_at']->toDateTimeString(),
                'ends_at' => $e['ends_at']->toDateTimeString(),
                'is_all_day' => $e['is_all_day'],
                'rrule' => $rrule,
                'recurrence_exceptions' => $rrule ? array_values(array_unique([...$e['exdates'], ...($exdates[$e['uid']] ?? [])])) : null,
            ];
        }

        $existing = $sub->events()->get()->keyBy('external_uid');
        $added = $updated = $removed = 0;

        DB::transaction(function () use ($sub, $wanted, $existing, &$added, &$updated, &$removed) {
            foreach ($wanted as $uid => $data) {
                $event = $existing->get($uid);
                if (! $event) {
                    $event = new Event($data);
                    $event->user_id = $sub->user_id;
                    $event->source = 'subscription';
                    $event->calendar_subscription_id = $sub->id;
                    $event->external_uid = $uid;
                    $event->save();
                    $added++;

                    continue;
                }

                $event->fill($data);
                if ($event->isDirty()) {
                    $event->save();
                    $updated++;
                }
            }

            $stale = $existing->keys()->diff(array_keys($wanted));
            $removed = $stale->count();
            if ($removed > 0) {
                Event::where('calendar_subscription_id', $sub->id)->whereIn('external_uid', $stale->all())->delete();
            }
        });

        if ($removed > 0) {
            // Bulk deletes skip the model observer that busts the calendar cache.
            Cache::increment("calendar:v:{$sub->user_id}") ?: Cache::forever("calendar:v:{$sub->user_id}", 1);
        }

        return ['added' => $added, 'updated' => $updated, 'removed' => $removed];
    }
}
