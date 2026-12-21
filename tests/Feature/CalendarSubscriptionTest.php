<?php

use App\Models\CalendarSubscription;
use App\Models\Event;
use App\Models\User;
use App\Services\SafeFetcher;
use App\Support\IcsParser;
use Illuminate\Support\Facades\Http;

const FEED_URL = 'https://school.example.org/calendar.ics';

function ics(string ...$events): string
{
    return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n".implode("\r\n", $events)."\r\nEND:VCALENDAR\r\n";
}

function vevent(string $uid, string $summary, string ...$props): string
{
    return implode("\r\n", ['BEGIN:VEVENT', "UID:{$uid}", "SUMMARY:{$summary}", ...$props, 'END:VEVENT']);
}

/** Resolves every host to a public address so no real DNS is needed. */
function publicDns(string $ip = '93.184.216.34'): void
{
    app()->bind(SafeFetcher::class, fn () => new class($ip) extends SafeFetcher
    {
        public function __construct(private string $ip) {}

        protected function resolve(string $host): array
        {
            return [$this->ip];
        }
    });
}

function subscribe($test, User $user, string $name = 'School')
{
    return $test->actingAs($user)->post('/calendar/subscriptions', ['name' => $name, 'url' => FEED_URL, 'color' => 'violet']);
}

beforeEach(fn () => publicDns());

test('the parser reads dates, times, zones, folded lines and repeats', function () {
    $events = IcsParser::parse(ics(
        vevent('a', 'All day', 'DTSTART;VALUE=DATE:20270105', 'DTEND;VALUE=DATE:20270107'),
        vevent('b', 'Timed', 'DTSTART:20270105T150000Z', 'DTEND:20270105T160000Z', 'DESCRIPTION:Line one\\nLine two with a long fold ', ' that continues'),
        vevent('c', 'Zoned', 'DTSTART;TZID=America/New_York:20270105T090000', 'DURATION:PT30M'),
        vevent('d', 'Weekly', 'DTSTART:20270105T150000Z', 'DTEND:20270105T160000Z', 'RRULE:FREQ=WEEKLY;BYDAY=TU', 'EXDATE:20270112T150000Z'),
        vevent('e', 'Cancelled', 'DTSTART:20270105T150000Z', 'STATUS:CANCELLED'),
    ), 'America/Chicago');

    expect($events)->toHaveCount(4);
    [$allDay, $timed, $zoned, $weekly] = $events;

    // Two-day all-day event in the family's zone (DTEND is exclusive): through the end of Jan 6.
    expect($allDay['is_all_day'])->toBeTrue()
        ->and($allDay['starts_at']->toIso8601String())->toBe('2027-01-05T06:00:00+00:00')
        ->and($allDay['ends_at']->toIso8601String())->toBe('2027-01-07T05:59:59+00:00');
    expect($timed['starts_at']->toIso8601String())->toBe('2027-01-05T15:00:00+00:00')
        ->and($timed['description'])->toBe("Line one\nLine two with a long fold that continues");
    expect($zoned['starts_at']->toIso8601String())->toBe('2027-01-05T14:00:00+00:00')
        ->and($zoned['ends_at']->toIso8601String())->toBe('2027-01-05T14:30:00+00:00');
    expect($weekly['rrule'])->toBe('FREQ=WEEKLY;BYDAY=TU')
        ->and($weekly['exdates'])->toBe(['2027-01-12T15:00:00+00:00']);
});

test('subscribing imports events, and they show on the calendar read-only', function () {
    Http::fake([FEED_URL => Http::response(ics(
        vevent('one', 'Picture day', 'DTSTART:'.now()->addDays(3)->utc()->format('Ymd\THis\Z'), 'DTEND:'.now()->addDays(3)->addHour()->utc()->format('Ymd\THis\Z')),
        vevent('two', 'Old news', 'DTSTART:20200101T100000Z', 'DTEND:20200101T110000Z'),
    ))]);
    $user = createAdminUser();

    subscribe($this, $user)->assertRedirect()->assertSessionHas('status');

    $sub = CalendarSubscription::first();
    expect($sub->user_id)->toBe($user->id)->and($sub->last_error)->toBeNull()->and($sub->last_synced_at)->not->toBeNull();
    // The old one-off is skipped; the upcoming one is kept.
    expect(Event::where('calendar_subscription_id', $sub->id)->pluck('title')->all())->toBe(['Picture day']);

    $json = $this->actingAs($user)->getJson('/events?start='.now()->subDay()->toDateString().'&end='.now()->addMonth()->toDateString())->assertOk()->json();
    expect($json)->toHaveCount(1)
        ->and($json[0]['source'])->toBe('subscription')
        ->and($json[0]['calendar_subscription']['name'])->toBe('School');

    $event = Event::first();
    $edit = ['title' => 'Hacked', 'start_date' => '2027-01-05', 'start_time' => '10:00', 'end_date' => '2027-01-05', 'end_time' => '11:00'];
    $this->putJson("/events/{$event->id}", $edit)->assertStatus(422);
    $this->deleteJson("/events/{$event->id}")->assertStatus(422);
    $this->patchJson("/events/{$event->id}/move", ['date' => now()->addDays(5)->toDateString()])->assertStatus(422);
    expect($event->fresh()->title)->toBe('Picture day');
});

test('a re-sync updates changed events and removes deleted ones', function () {
    $day = now()->addDays(4)->utc();
    $at = fn (int $h) => $day->copy()->setTime($h, 0)->format('Ymd\THis\Z');
    $user = createAdminUser();

    Http::fake([FEED_URL => Http::sequence()
        ->push(ics(
            vevent('keep', 'Concert', "DTSTART:{$at(18)}", "DTEND:{$at(19)}"),
            vevent('gone', 'Cancelled soon', "DTSTART:{$at(10)}", "DTEND:{$at(11)}"),
        ))
        ->push(ics(
            vevent('keep', 'Concert (moved)', "DTSTART:{$at(20)}", "DTEND:{$at(21)}"),
            vevent('new', 'Bake sale', "DTSTART:{$at(12)}", "DTEND:{$at(13)}"),
        ))]);
    subscribe($this, $user);
    expect(Event::count())->toBe(2);

    $sub = CalendarSubscription::first();
    $this->post("/calendar/subscriptions/{$sub->id}/sync")->assertSessionHas('status', 'Updated: 1 new, 1 changed, 1 removed.');

    expect(Event::orderBy('title')->pluck('title')->all())->toBe(['Bake sale', 'Concert (moved)']);
});

test('an override of one occurrence hides the original slot and keeps the changed copy', function () {
    $start = now()->addDay()->utc()->setTime(15, 0);
    $second = $start->copy()->addWeek();
    $fmt = fn ($d) => $d->format('Ymd\THis\Z');
    Http::fake([FEED_URL => Http::response(ics(
        vevent('series', 'Practice', 'DTSTART:'.$fmt($start), 'DTEND:'.$fmt($start->copy()->addHour()), 'RRULE:FREQ=WEEKLY;COUNT=4'),
        vevent('series', 'Practice (gym)', 'RECURRENCE-ID:'.$fmt($second), 'DTSTART:'.$fmt($second->copy()->addHour()), 'DTEND:'.$fmt($second->copy()->addHours(2))),
    ))]);
    $user = createAdminUser();
    subscribe($this, $user);

    $master = Event::whereNotNull('rrule')->first();
    expect($master->recurrence_exceptions)->toBe([$second->toIso8601String()]);

    $titles = collect($this->actingAs($user)->getJson('/events?start='.now()->toDateString().'&end='.now()->addMonths(2)->toDateString())->json())->pluck('title')->countBy();
    expect($titles['Practice'])->toBe(3)->and($titles['Practice (gym)'])->toBe(1);
});

test('a feed that cannot be read keeps what was imported and shows why', function () {
    $at = now()->addDays(2)->utc()->format('Ymd\THis\Z');
    Http::fake([FEED_URL => Http::sequence()
        ->push(ics(vevent('x', 'Kept', "DTSTART:{$at}", "DTEND:{$at}")))
        ->push('<html>nope</html>')]);
    $user = createAdminUser();
    subscribe($this, $user);

    $sub = CalendarSubscription::first();
    $this->post("/calendar/subscriptions/{$sub->id}/sync")->assertSessionHasErrors('url');

    expect($sub->fresh()->last_error)->toContain('not a calendar feed')->and(Event::count())->toBe(1);
});

test('links to private addresses are refused', function () {
    publicDns('127.0.0.1');
    Http::fake();
    $user = createAdminUser();

    $this->actingAs($user)->post('/calendar/subscriptions', ['name' => 'Evil', 'url' => 'http://internal.example/feed.ics', 'color' => 'blue'])->assertSessionHasErrors('url');

    Http::assertNothingSent();
    expect(Event::count())->toBe(0);
});

test('webcal links work and non-calendar schemes are rejected', function () {
    $at = now()->addDays(2)->utc()->format('Ymd\THis\Z');
    Http::fake([FEED_URL => Http::response(ics(vevent('w', 'Webcal event', "DTSTART:{$at}", "DTEND:{$at}")))]);
    $user = createAdminUser();

    $this->actingAs($user)->post('/calendar/subscriptions', ['name' => 'W', 'url' => 'webcal://school.example.org/calendar.ics', 'color' => 'blue'])->assertSessionHasNoErrors();
    expect(CalendarSubscription::first()->url)->toBe(FEED_URL);

    $this->post('/calendar/subscriptions', ['name' => 'X', 'url' => 'file:///etc/passwd', 'color' => 'blue'])->assertSessionHasErrors('url');
    $this->post('/calendar/subscriptions', ['name' => 'X', 'url' => 'https://school.example.org/x.ics', 'color' => 'nope'])->assertSessionHasErrors('color');
});

test('only people who can edit events manage subscriptions, and only within their own family', function () {
    $at = now()->addDays(2)->utc()->format('Ymd\THis\Z');
    Http::fake([FEED_URL => Http::response(ics(vevent('s', 'Event', "DTSTART:{$at}", "DTEND:{$at}")))]);
    $owner = createAdminUser();
    subscribe($this, $owner);
    $sub = CalendarSubscription::first();

    $child = createUserWithRole('child');
    $this->actingAs($child)->get('/calendar/subscriptions')->assertOk();
    $this->post('/calendar/subscriptions', ['name' => 'Mine', 'url' => FEED_URL, 'color' => 'blue'])->assertForbidden();

    $stranger = createAdminUser();
    $this->actingAs($stranger)->get('/calendar/subscriptions')->assertInertia(fn ($p) => $p->has('subscriptions', 0));
    $this->post("/calendar/subscriptions/{$sub->id}/sync")->assertForbidden();
    $this->delete("/calendar/subscriptions/{$sub->id}")->assertForbidden();
    expect(CalendarSubscription::count())->toBe(1);

    $this->actingAs($owner)->delete("/calendar/subscriptions/{$sub->id}")->assertRedirect();
    expect(CalendarSubscription::count())->toBe(0)->and(Event::count())->toBe(0);
});

test('subscribed events are not re-exported in the family feed', function () {
    $at = now()->addDays(2)->utc()->format('Ymd\THis\Z');
    Http::fake([FEED_URL => Http::response(ics(vevent('s', 'Outside event', "DTSTART:{$at}", "DTEND:{$at}")))]);
    $user = createAdminUser();
    subscribe($this, $user);
    Event::create(['user_id' => $user->id, 'title' => 'Family event', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour()]);

    $ics = (new App\Services\CalendarFeedService)->build($user);
    expect($ics)->toContain('Family event')->not->toContain('Outside event');
});

test('the scheduled command only refreshes feeds that are due and survives a broken one', function () {
    $at = now()->addDays(2)->utc()->format('Ymd\THis\Z');
    Http::fake([
        'good.example.org/*' => Http::response(ics(vevent('g', 'Good', "DTSTART:{$at}", "DTEND:{$at}"))),
        'bad.example.org/*' => Http::response('boom', 500),
    ]);
    $user = createAdminUser();
    $due = $user->calendarSubscriptions()->create(['name' => 'Good', 'url' => 'https://good.example.org/a.ics', 'color' => 'blue']);
    $broken = $user->calendarSubscriptions()->create(['name' => 'Bad', 'url' => 'https://bad.example.org/a.ics', 'color' => 'blue']);
    $fresh = $user->calendarSubscriptions()->create(['name' => 'Fresh', 'url' => 'https://fresh.example.org/a.ics', 'color' => 'blue', 'last_synced_at' => now()->subMinutes(10)]);

    $this->artisan('calendars:sync')->assertSuccessful();

    expect(Event::where('calendar_subscription_id', $due->id)->count())->toBe(1)
        ->and($broken->fresh()->last_error)->not->toBeNull()
        ->and($fresh->fresh()->last_synced_at->diffInMinutes(now()))->toBeLessThan(11);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'fresh.example.org'));
});
