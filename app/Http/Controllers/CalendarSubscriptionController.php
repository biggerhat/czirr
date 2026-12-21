<?php

namespace App\Http\Controllers;

use App\Http\Requests\Calendar\CalendarSubscriptionRequest;
use App\Models\CalendarSubscription;
use App\Services\CalendarSubscriptionSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Subscribed outside calendars (school, sports, holidays), read-only on the family calendar. */
class CalendarSubscriptionController extends Controller
{
    public function index(Request $request): Response
    {
        $ownerId = $request->user()->familyOwnerId();

        return Inertia::render('calendar/Subscriptions', [
            'subscriptions' => CalendarSubscription::where('user_id', $ownerId)
                ->withCount('events')
                ->orderBy('name')
                ->get()
                ->map(fn (CalendarSubscription $s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'url' => $s->url,
                    'color' => $s->color,
                    'events_count' => $s->events_count,
                    'last_synced_at' => $s->last_synced_at?->toIso8601String(),
                    'last_error' => $s->last_error,
                ]),
            'colors' => CalendarSubscription::COLORS,
            'canManage' => $request->user()->can('events.edit'),
        ]);
    }

    public function store(CalendarSubscriptionRequest $request, CalendarSubscriptionSync $sync): JsonResponse|RedirectResponse
    {
        $data = $request->validated();

        try {
            $data['url'] = CalendarSubscriptionSync::normalizeUrl($data['url']);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['url' => $e->getMessage()]);
        }

        // Cap the number of feeds per family so a runaway script can't make the scheduler fetch forever.
        $owner = $request->user()->familyOwner();
        if ($owner->calendarSubscriptions()->count() >= 20) {
            return back()->withErrors(['url' => 'You can subscribe to at most 20 calendars.']);
        }

        /** @var CalendarSubscription $sub */
        $sub = $owner->calendarSubscriptions()->create($data);

        return $this->runSync($sync, $sub, 'Subscribed');
    }

    public function update(CalendarSubscriptionRequest $request, CalendarSubscription $subscription): RedirectResponse
    {
        $this->authorizeOwner($request, $subscription);
        $data = $request->validated();

        if (isset($data['url'])) {
            try {
                $data['url'] = CalendarSubscriptionSync::normalizeUrl($data['url']);
            } catch (InvalidArgumentException $e) {
                return back()->withErrors(['url' => $e->getMessage()]);
            }
        }

        $subscription->update($data);

        return back()->with('status', 'Saved');
    }

    public function sync(Request $request, CalendarSubscription $subscription, CalendarSubscriptionSync $sync): RedirectResponse
    {
        abort_unless($request->user()->can('events.edit'), 403);
        $this->authorizeOwner($request, $subscription);

        return $this->runSync($sync, $subscription, 'Updated');
    }

    public function destroy(Request $request, CalendarSubscription $subscription): RedirectResponse
    {
        abort_unless($request->user()->can('events.edit'), 403);
        $this->authorizeOwner($request, $subscription);

        $subscription->delete();
        // The DB cascade removes its events without firing the observer that busts the calendar cache.
        \Illuminate\Support\Facades\Cache::increment("calendar:v:{$subscription->user_id}")
            ?: \Illuminate\Support\Facades\Cache::forever("calendar:v:{$subscription->user_id}", 1);

        return back()->with('status', 'Unsubscribed');
    }

    private function runSync(CalendarSubscriptionSync $sync, CalendarSubscription $sub, string $verb): RedirectResponse
    {
        try {
            $r = $sync->sync($sub);
        } catch (\Throwable $e) {
            // The subscription is kept (with the reason shown) so a flaky feed can be retried later.
            return back()->withErrors(['url' => $sub->last_error ?? 'Could not read that calendar.']);
        }

        return back()->with('status', "{$verb}: {$r['added']} new, {$r['updated']} changed, {$r['removed']} removed.");
    }

    private function authorizeOwner(Request $request, CalendarSubscription $subscription): void
    {
        abort_unless($subscription->user_id === $request->user()->familyOwnerId(), 403);
    }
}
