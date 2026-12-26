<?php

use App\Services\HolidayService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => Cache::flush());

function fakeNager(): void
{
    Http::fake(['date.nager.at/*' => Http::response([
        ['date' => '2027-07-04', 'localName' => 'Independence Day', 'name' => 'Independence Day', 'global' => true],
        ['date' => '2027-03-01', 'localName' => 'Local', 'name' => 'County only day', 'global' => false],
        ['date' => '2027-12-25', 'localName' => 'Christmas Day', 'name' => 'Christmas Day', 'global' => true],
    ])]);
}

test('holidays appear on the calendar once a country is chosen, as read-only all-day items', function () {
    fakeNager();
    $owner = createAdminUser();

    $url = '/events?start=2027-06-27&end=2027-08-07&timezone=America/New_York';
    expect(collect($this->actingAs($owner)->getJson($url)->json())->where('source', 'holiday'))->toBeEmpty();

    $this->actingAs($owner)->putJson('/holidays', ['country' => 'US'])->assertOk();

    $holidays = collect($this->actingAs($owner)->getJson($url)->json())->where('source', 'holiday')->values();
    expect($holidays)->toHaveCount(1)
        ->and($holidays[0]['title'])->toBe('Independence Day')
        ->and($holidays[0]['is_all_day'])->toBeTrue()
        ->and($holidays[0]['starts_at'])->toStartWith('2027-07-04T12:00:00')
        ->and($holidays[0]['id'])->toBeString();
});

test('only nationwide holidays are kept', function () {
    fakeNager();
    expect(collect(app(HolidayService::class)->year('US', 2027))->pluck('name')->all())->toBe(['Independence Day', 'Christmas Day']);
});

test('a down holiday service shows none and is not hammered', function () {
    Http::fake(['date.nager.at/*' => Http::response('nope', 500)]);
    expect(app(HolidayService::class)->year('US', 2027))->toBe([]);
    Http::assertSentCount(1);
    app(HolidayService::class)->year('US', 2027); // the failure is remembered briefly
    Http::assertSentCount(1);
});

test('the country is validated, family-wide and needs family.edit', function () {
    fakeNager();
    $owner = createAdminUser();
    $this->actingAs($owner)->putJson('/holidays', ['country' => 'XX'])->assertUnprocessable();
    $this->actingAs($owner)->putJson('/holidays', ['country' => 'CA'])->assertOk();
    expect($owner->fresh()->holiday_country)->toBe('CA');

    $this->actingAs($owner)->putJson('/holidays', ['country' => null])->assertOk();
    expect($owner->fresh()->holiday_country)->toBeNull();

    $kid = createUserWithRole('child');
    $this->actingAs($kid)->putJson('/holidays', ['country' => 'US'])->assertForbidden();
});

test('the calendar page carries the holiday setting', function () {
    $owner = createAdminUser();
    $owner->forceFill(['holiday_country' => 'GB'])->save();
    $this->actingAs($owner)->get('/calendar')->assertInertia(fn ($p) => $p
        ->where('holidays.country', 'GB')->where('holidays.canEdit', true)->has('holidays.countries'));
});

test('the dashboard day window shows a holiday only on its own day, in the viewer\'s timezone', function () {
    fakeNager();
    $owner = createAdminUser();
    $this->actingAs($owner)->putJson('/holidays', ['country' => 'US'])->assertOk();
    $holidays = fn (string $start, string $end, string $tz) => collect($this->actingAs($owner)->getJson("/events?start={$start}&end={$end}&timezone={$tz}")->json())->where('source', 'holiday')->count();

    // New York, Christmas Day itself, then the day after (what the dashboard asks for).
    expect($holidays('2027-12-25T05:00:00.000Z', '2027-12-26T04:59:59.999Z', 'America/New_York'))->toBe(1);
    expect($holidays('2027-12-26T05:00:00.000Z', '2027-12-27T04:59:59.999Z', 'America/New_York'))->toBe(0);
    // Tokyo is ahead of UTC: its Dec 25 starts on Dec 24 UTC and still counts; its Dec 26 does not.
    expect($holidays('2027-12-24T15:00:00.000Z', '2027-12-25T14:59:59.999Z', 'Asia/Tokyo'))->toBe(1);
    expect($holidays('2027-12-25T15:00:00.000Z', '2027-12-26T14:59:59.999Z', 'Asia/Tokyo'))->toBe(0);
});
