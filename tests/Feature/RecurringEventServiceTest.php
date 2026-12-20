<?php

use App\Models\Event;
use App\Models\User;
use App\Services\RecurringEventService;
use Carbon\Carbon;

beforeEach(function () {
    $this->svc = new RecurringEventService;
    $this->owner = User::factory()->create();
    // A Monday, 9am UTC, weekly
    $this->master = Event::factory()->recurring('FREQ=WEEKLY;BYDAY=MO')->create([
        'user_id' => $this->owner->id,
        'starts_at' => Carbon::parse('2030-01-07 09:00:00', 'UTC'),
        'ends_at' => Carbon::parse('2030-01-07 10:00:00', 'UTC'),
    ]);
});

function occurrenceStarts(array $occurrences): array
{
    return array_map(fn ($o) => Carbon::parse($o['starts_at'])->toDateString(), $occurrences);
}

test('weekly events expand into one occurrence per week inside the range', function () {
    $occ = $this->svc->expandEventsForRange(
        collect([$this->master]),
        Carbon::parse('2030-01-01', 'UTC'),
        Carbon::parse('2030-01-31', 'UTC'),
        'UTC',
    );

    expect(occurrenceStarts($occ))->toBe(['2030-01-07', '2030-01-14', '2030-01-21', '2030-01-28'])
        ->and($occ[0]['master_event_id'])->toBe($this->master->id)
        ->and(Carbon::parse($occ[0]['ends_at'])->diffInMinutes(Carbon::parse($occ[0]['starts_at'])))->toEqual(-60.0);
});

test('non recurring events and malformed rules are skipped safely', function () {
    $plain = Event::factory()->create(['user_id' => $this->owner->id]);
    $bad = Event::factory()->recurring('NOT-A-RULE')->create(['user_id' => $this->owner->id]);

    $occ = $this->svc->expandEventsForRange(collect([$plain, $bad]), Carbon::parse('2020-01-01'), Carbon::parse('2040-01-01'), 'UTC');

    expect($occ)->toBe([]);
});

test('deleting one occurrence excludes it from expansion', function () {
    $this->svc->deleteSingleOccurrence($this->master, '2030-01-14T09:00:00+00:00');

    $occ = $this->svc->expandEventsForRange(
        collect([$this->master->fresh()]), Carbon::parse('2030-01-01'), Carbon::parse('2030-01-31'), 'UTC',
    );

    expect(occurrenceStarts($occ))->toBe(['2030-01-07', '2030-01-21', '2030-01-28']);
});

test('editing one occurrence creates an exception and hides the original', function () {
    $exception = $this->svc->editSingleOccurrence($this->master, '2030-01-14T09:00:00+00:00', [
        'title' => 'Moved meeting',
        'starts_at' => Carbon::parse('2030-01-15 15:00:00', 'UTC'),
        'ends_at' => Carbon::parse('2030-01-15 16:00:00', 'UTC'),
    ]);

    expect($exception->recurring_event_id)->toBe($this->master->id)
        ->and($exception->rrule)->toBeNull()
        ->and($exception->title)->toBe('Moved meeting');

    $occ = $this->svc->expandEventsForRange(
        collect([$this->master->fresh()]), Carbon::parse('2030-01-01'), Carbon::parse('2030-01-31'), 'UTC',
    );
    expect(occurrenceStarts($occ))->not->toContain('2030-01-14');
});

test('deleting this and future ends the series with an UNTIL', function () {
    $this->svc->deleteThisAndFuture($this->master, '2030-01-21T09:00:00+00:00', 'UTC');

    $master = $this->master->fresh();
    expect($master->rrule)->toContain('UNTIL=20300120T235959Z');

    $occ = $this->svc->expandEventsForRange(
        collect([$master]), Carbon::parse('2030-01-01'), Carbon::parse('2030-02-28'), 'UTC',
    );
    expect(occurrenceStarts($occ))->toBe(['2030-01-07', '2030-01-14']);
});

test('deleting from the first occurrence removes the whole series', function () {
    $this->svc->deleteThisAndFuture($this->master, '2030-01-07T09:00:00+00:00', 'UTC');

    expect(Event::find($this->master->id))->toBeNull();
});

test('editing this and future splits into two series', function () {
    $new = $this->svc->editThisAndFuture($this->master, '2030-01-21T09:00:00+00:00', [
        'title' => 'New schedule',
        'starts_at' => Carbon::parse('2030-01-21 18:00:00', 'UTC'),
        'ends_at' => Carbon::parse('2030-01-21 19:00:00', 'UTC'),
    ], 'UTC');

    expect($this->master->fresh()->rrule)->toContain('UNTIL=')
        ->and($new->id)->not->toBe($this->master->id)
        ->and($new->rrule)->not->toContain('UNTIL')
        ->and($new->title)->toBe('New schedule');
});

/** Reference answer: plain Recurr from DTSTART (only valid while the series is younger than its occurrence cap). */
function referenceStarts(string $rrule, Carbon $start, Carbon $from, Carbon $to, string $tz): array
{
    $rule = new Recurr\Rule($rrule, $start->copy()->setTimezone($tz));
    $constraint = new Recurr\Transformer\Constraint\BetweenConstraint($from->copy()->setTimezone($tz), $to->copy()->setTimezone($tz), true);

    return collect((new Recurr\Transformer\ArrayTransformer)->transform($rule, $constraint, 366))
        ->map(fn ($r) => Carbon::instance($r->getStart())->setTimezone('UTC')->toIso8601String())->all();
}

test('fast-forwarding a long-running series gives exactly the same occurrences', function (string $tz) {
    $from = Carbon::parse('2027-03-01 00:00', $tz)->utc();
    $to = $from->copy()->addDays(42);
    $rules = ['FREQ=DAILY', 'FREQ=DAILY;INTERVAL=3', 'FREQ=WEEKLY', 'FREQ=WEEKLY;BYDAY=MO,WE,FR', 'FREQ=WEEKLY;INTERVAL=2;BYDAY=TU,TH', 'FREQ=WEEKLY;INTERVAL=3', 'FREQ=MONTHLY', 'FREQ=MONTHLY;BYMONTHDAY=15', 'FREQ=MONTHLY;INTERVAL=3;BYMONTHDAY=31', 'FREQ=MONTHLY;BYMONTHDAY=29', 'FREQ=YEARLY', 'FREQ=YEARLY;INTERVAL=2', 'FREQ=DAILY;UNTIL=20270310T000000Z', 'FREQ=WEEKLY;UNTIL=20270320', 'FREQ=MONTHLY;COUNT=5', 'FREQ=DAILY;COUNT=400'];
    foreach ($rules as $rule) {
        foreach ([3, 40, 119, 250, 400, 600] as $daysBefore) {
            // Include a start that isn't on one of the BYDAY days, and different hours (DST shifts matter in Chicago).
            foreach (['08:00', '23:30', '01:30'] as $time) {
                $start = Carbon::parse($from->toDateString().' '.$time, $tz)->subDays($daysBefore)->utc();
                $e = Event::factory()->recurring($rule)->create(['user_id' => $this->owner->id, 'starts_at' => $start, 'ends_at' => $start->copy()->addHour()]);
                $got = collect($this->svc->expandEventsForRange(collect([$e]), $from, $to, $tz))->pluck('starts_at')->map(fn ($s) => Carbon::parse($s)->toIso8601String())->all();
                expect($got)->toEqual(referenceStarts($rule, $start, $from, $to, $tz), "{$rule} started {$daysBefore}d before, {$time}, {$tz}");
            }
        }
    }
})->with(['UTC', 'America/Chicago', 'Pacific/Auckland']);

test('a daily event that started years ago still shows up', function () {
    $start = Carbon::parse('2023-01-02 08:00', 'UTC');
    $e = Event::factory()->recurring('FREQ=DAILY')->create(['user_id' => $this->owner->id, 'starts_at' => $start, 'ends_at' => $start->copy()->addHour()]);

    $occ = $this->svc->expandEventsForRange(collect([$e]), Carbon::parse('2027-03-01', 'UTC'), Carbon::parse('2027-03-14 23:59', 'UTC'), 'UTC');

    expect($occ)->toHaveCount(14);
    $w = Event::factory()->recurring('FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR,SA,SU')->create(['user_id' => $this->owner->id, 'starts_at' => Carbon::parse('2012-01-02 08:00', 'UTC'), 'ends_at' => Carbon::parse('2012-01-02 09:00', 'UTC')]);
    expect($this->svc->expandEventsForRange(collect([$w]), Carbon::parse('2027-03-01', 'UTC'), Carbon::parse('2027-03-14 23:59', 'UTC'), 'UTC'))->toHaveCount(14);
});

test('a daily event keeps its local wall-clock time across a DST change', function () {
    $tz = 'America/Chicago';
    $start = Carbon::parse('2027-02-20 08:00', $tz)->utc();
    $e = Event::factory()->recurring('FREQ=DAILY')->create(['user_id' => $this->owner->id, 'starts_at' => $start, 'ends_at' => $start->copy()->addHour()]);

    $occ = $this->svc->expandEventsForRange(collect([$e]), Carbon::parse('2027-03-10', $tz)->utc(), Carbon::parse('2027-03-20', $tz)->utc(), $tz);

    expect($occ)->not->toBeEmpty();
    foreach ($occ as $o) {
        expect(Carbon::parse($o['starts_at'])->setTimezone($tz)->format('H:i'))->toBe('08:00');
    }
});
