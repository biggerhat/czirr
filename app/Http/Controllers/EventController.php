<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEventRequest;
use App\Http\Requests\UpdateEventRequest;
use App\Models\Event;
use App\Services\RecurringEventService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class EventController extends Controller
{
    public function __construct(
        private RecurringEventService $recurringService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after_or_equal:start'],
            'timezone' => ['nullable', 'timezone:all'],
        ]);

        $timezone = $request->input('timezone') ?: 'UTC';
        $start = Carbon::parse($request->input('start'), $timezone)->utc();
        $end = Carbon::parse($request->input('end'), $timezone)->utc();

        // Cap the window: recurring events are expanded across the whole range.
        abort_if($start->diffInDays($end) > 800, 422, 'Date range too large.');

        $userId = $request->user()->familyOwnerId();

        $version = Cache::get("calendar:v:{$userId}", 0);
        $cacheKey = "calendar:json:{$userId}:{$version}:".md5("{$start->timestamp}:{$end->timestamp}");

        // The encoded JSON is cached, so a warm hit skips unserialising and re-encoding a large array.
        $country = $request->user()->familyOwner()->holiday_country;

        $json = Cache::remember($cacheKey, now()->addMinutes(5), function () use ($userId, $start, $end, $timezone, $country) {
            // Pre-fetch attended event IDs to avoid repeated correlated subqueries
            $attendeeEventIds = DB::table('event_attendees')
                ->where('user_id', $userId)
                ->pluck('event_id');

            // Single query: all relevant events (regular + recurring masters + exceptions)
            // - Regular/exceptions: starts_at <= end AND ends_at >= start
            // - Recurring masters: starts_at <= end (no end filter — occurrences may extend beyond)
            $allUserEvents = Event::with(['owner:id,name,email', 'attendees:id,name,email', 'familyMembers:id,name,nickname,color', 'eventType:id,name', 'calendarSubscription:id,name,color'])
                ->where(function ($query) use ($userId, $attendeeEventIds) {
                    $query->where('user_id', $userId);
                    if ($attendeeEventIds->isNotEmpty()) {
                        $query->orWhereIn('id', $attendeeEventIds);
                    }
                })
                ->where('starts_at', '<=', $end)
                ->where(function ($query) use ($start) {
                    $query->where('ends_at', '>=', $start)
                        ->orWhereNotNull('rrule');
                })
                ->orderBy('starts_at')
                ->get();

            // Partition into regular events, recurring masters, and exceptions
            $regularEvents = [];
            $masters = collect();
            $exceptions = [];

            foreach ($allUserEvents as $event) {
                if ($event->isRecurring()) {
                    $masters->push($event);
                } elseif ($event->isException()) {
                    $event->setAttribute('is_occurrence', true);
                    $event->setAttribute('is_exception', true);
                    $event->setAttribute('master_event_id', $event->recurring_event_id);
                    $event->setAttribute('occurrence_start', $event->original_start?->toIso8601String());
                    $exceptions[] = $event;
                } else {
                    $regularEvents[] = $event;
                }
            }

            // Expand recurring masters into virtual occurrences
            $occurrences = $this->recurringService->expandEventsForRange($masters, $start, $end, $timezone);

            // Merge and sort
            return json_encode(
                collect($regularEvents)
                    ->concat($occurrences)
                    ->concat($exceptions)
                    ->concat($country ? $this->holidayEvents($country, $userId, $start, $end, $timezone) : [])
                    ->sortBy('starts_at')
                    ->values()
                    ->toArray(),
                JSON_THROW_ON_ERROR,
            );
        });

        return JsonResponse::fromJsonString($json);
    }

    /**
     * Public holidays as read-only, all-day pseudo events (`source` = holiday, string id). They are never stored.
     *
     * @return list<array<string, mixed>>
     */
    private function holidayEvents(string $country, int $ownerId, Carbon $start, Carbon $end, string $timezone): array
    {
        // A holiday belongs to a calendar DATE, so compare dates in the viewer's own timezone. (Asking for the day
        // before the window, as this once did, put yesterday's holiday on the dashboard's "Today" list.)
        $from = $start->copy()->setTimezone($timezone);
        $to = $end->copy()->setTimezone($timezone);

        return array_map(fn (array $h) => [
            'id' => 'holiday-'.$h['date'].'-'.md5($h['name']),
            'user_id' => $ownerId,
            'title' => $h['name'],
            'description' => null,
            // Midday UTC, like every all-day event, so the date holds in any timezone.
            'starts_at' => Carbon::parse($h['date'], 'UTC')->midDay()->toIso8601String(),
            'ends_at' => Carbon::parse($h['date'], 'UTC')->midDay()->toIso8601String(),
            'is_all_day' => true,
            'rrule' => null,
            'source' => 'holiday',
            'event_type_id' => null,
            'attendees' => [],
            'family_members' => [],
        ], app(\App\Services\HolidayService::class)->between($country, $from, $to));
    }

    public function store(StoreEventRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $owner = $request->user()->familyOwner();

        /** @var Event $event */
        $event = $owner->events()->create($request->safe()->only([
            'title', 'description', 'starts_at', 'ends_at', 'is_all_day', 'rrule', 'event_type_id', 'reminder_minutes',
        ]));

        $event->attendees()->sync($validated['attendee_ids'] ?? []);
        $event->familyMembers()->sync($validated['family_member_ids'] ?? []);

        $event->load(['owner:id,name,email', 'attendees:id,name,email', 'familyMembers:id,name,nickname,color', 'eventType:id,name']);

        return response()->json($event, 201);
    }

    /**
     * Drag-and-drop: move a one-off event to another day, keeping its time of day.
     * Recurring events are deliberately excluded — moving one needs the this/following/all choice.
     */
    public function move(Request $request, Event $event): JsonResponse
    {
        abort_unless($event->user_id === $request->user()->familyOwnerId(), 404);
        $this->refuseSubscribed($event);
        abort_if($event->isRecurring() || $event->recurring_event_id !== null, 422, 'Open a repeating event to change it.');

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'timezone' => ['nullable', 'timezone'],
        ]);
        $tz = $data['timezone'] ?? $request->user()->timezone ?: 'UTC';

        $start = $event->starts_at->copy()->setTimezone($tz);
        $days = (int) $start->copy()->startOfDay()->diffInDays(Carbon::parse($data['date'], $tz)->startOfDay(), false);

        if ($days !== 0) {
            // Shift by whole local days so the wall-clock time survives daylight saving changes.
            $event->starts_at = $start->copy()->addDays($days)->utc();
            $event->ends_at = $event->ends_at->copy()->setTimezone($tz)->addDays($days)->utc();
            $event->save();
        }

        $event->load(['owner:id,name,email', 'attendees:id,name,email', 'familyMembers:id,name,nickname,color', 'eventType:id,name']);

        return response()->json($event);
    }

    public function update(UpdateEventRequest $request, Event $event): JsonResponse
    {
        $this->refuseSubscribed($event);
        $validated = $request->validated();
        $editMode = $validated['edit_mode'] ?? 'all';
        $occurrenceStart = $validated['occurrence_start'] ?? null;

        $data = $request->safe()->only([
            'title', 'description', 'starts_at', 'ends_at', 'is_all_day', 'rrule', 'event_type_id', 'reminder_minutes',
        ]);

        $familyMemberIds = $validated['family_member_ids'] ?? [];

        if ($event->isRecurring() && $occurrenceStart) {
            if ($editMode === 'single') {
                $result = $this->recurringService->editSingleOccurrence($event, $occurrenceStart, $data);
                $result->familyMembers()->sync($familyMemberIds);
                $result->load(['owner:id,name,email', 'attendees:id,name,email', 'familyMembers:id,name,nickname,color', 'eventType:id,name']);

                return response()->json($result);
            }

            if ($editMode === 'future') {
                $timezone = $request->input('timezone', 'UTC');
                $result = $this->recurringService->editThisAndFuture($event, $occurrenceStart, $data, $timezone);
                $result->familyMembers()->sync($familyMemberIds);
                $result->load(['owner:id,name,email', 'attendees:id,name,email', 'familyMembers:id,name,nickname,color', 'eventType:id,name']);

                return response()->json($result);
            }
        }

        // 'all' mode or non-recurring event
        $event->update($data);

        if (array_key_exists('attendee_ids', $validated)) {
            $event->attendees()->sync($validated['attendee_ids'] ?? []);
        }
        $event->familyMembers()->sync($familyMemberIds);

        $event->load(['owner:id,name,email', 'attendees:id,name,email', 'familyMembers:id,name,nickname,color', 'eventType:id,name']);

        return response()->json($event);
    }

    public function destroy(Request $request, Event $event): JsonResponse
    {
        $this->refuseSubscribed($event);
        Gate::authorize('delete', $event);

        $deleteMode = $request->input('delete_mode', 'all');
        $occurrenceStart = $request->input('occurrence_start');
        $timezone = $request->input('timezone', 'UTC');

        if ($event->isRecurring() && $occurrenceStart) {
            if ($deleteMode === 'single') {
                $this->recurringService->deleteSingleOccurrence($event, $occurrenceStart);

                return response()->json(null, 204);
            }

            if ($deleteMode === 'future') {
                $this->recurringService->deleteThisAndFuture($event, $occurrenceStart, $timezone);

                return response()->json(null, 204);
            }
        }

        // 'all' mode or non-recurring: delete the event entirely
        $event->delete();

        return response()->json(null, 204);
    }

    /** Events from a subscribed calendar belong to the feed: edits would be overwritten on the next sync. */
    private function refuseSubscribed(Event $event): void
    {
        abort_if($event->source === 'subscription', 422, 'This event comes from a subscribed calendar. Change it there, or unsubscribe.');
    }
}
