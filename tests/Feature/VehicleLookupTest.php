<?php

use App\Models\FamilyMember;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\PushAlert;
use App\Services\VehicleLookup;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

const GOOD_VIN = '1HGCM82633A004352';

function vpicOk(): array
{
    return ['Results' => [['Make' => 'HONDA', 'Model' => 'Accord', 'ModelYear' => '2003', 'Trim' => 'EX', 'BodyClass' => 'Coupe', 'FuelTypePrimary' => 'Gasoline', 'EngineCylinders' => '6', 'DisplacementL' => '3.0', 'ErrorCode' => '0']]];
}

function recallRows(): array
{
    return ['Count' => 2, 'results' => [
        ['NHTSACampaignNumber' => '20V123', 'ReportReceivedDate' => '05/01/2027', 'Component' => 'AIR BAGS', 'Summary' => 'Inflator may rupture.', 'Consequence' => 'Injury', 'Remedy' => 'Dealer will replace the inflator.', 'parkOutSide' => true],
        ['NHTSACampaignNumber' => '19V001', 'ReportReceivedDate' => '10/01/2019', 'Component' => 'FUEL SYSTEM', 'Summary' => 'Leak.', 'Consequence' => 'Fire', 'Remedy' => 'Replace hose.', 'parkOutSide' => false],
    ]];
}

test('a VIN is decoded through NHTSA and cleaned up', function () {
    Http::fake(['vpic.nhtsa.dot.gov/*' => Http::response(vpicOk())]);
    $owner = createAdminUser();
    $this->actingAs($owner)->getJson('/vehicles/vin/'.GOOD_VIN)->assertOk()
        ->assertJson(['year' => 2003, 'make' => 'Honda', 'model' => 'Accord', 'trim' => 'EX', 'engine' => '3L 6-cyl']);
    // Only the VIN went out, with a generic agent, to the fixed host.
    Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://vpic.nhtsa.dot.gov/') && $r->hasHeader('User-Agent', 'FamilyApp/1.0') && ! str_contains($r->url(), $owner->email));
});

test('bad, unreadable and unreachable VIN lookups are told apart', function () {
    $owner = createAdminUser();
    $this->actingAs($owner)->getJson('/vehicles/vin/TOOSHORT')->assertUnprocessable();
    $this->actingAs($owner)->getJson('/vehicles/vin/1HGCM82633A00435I')->assertUnprocessable(); // contains I

    // Http::fake keeps its first stub, so one fake reads what this test sets.
    $reply = ['body' => ['Results' => [['Make' => '', 'Model' => '', 'ModelYear' => '']]], 'status' => 200];
    Http::fake(function () use (&$reply) {
        return Http::response($reply['body'], $reply['status']);
    });
    $this->actingAs($owner)->getJson('/vehicles/vin/'.GOOD_VIN)->assertNotFound();

    Cache::flush();
    $reply = ['body' => 'down', 'status' => 500];
    $this->actingAs($owner)->getJson('/vehicles/vin/'.GOOD_VIN)->assertStatus(503);
    // An outage is not remembered as "unknown VIN".
    $reply = ['body' => vpicOk(), 'status' => 200];
    $this->actingAs($owner)->getJson('/vehicles/vin/'.GOOD_VIN)->assertOk();
});

test('recalls are listed for the vehicle, newest first, family-scoped', function () {
    Http::fake(['api.nhtsa.gov/*' => Http::response(recallRows())]);
    $owner = createAdminUser();
    $v = $owner->vehicles()->create(['name' => 'Accord', 'make' => 'Honda', 'model' => 'Accord', 'year' => 2003]);
    $res = $this->actingAs($owner)->getJson("/vehicles/{$v->id}/recalls")->assertOk()->json('recalls');
    expect($res)->toHaveCount(2)->and($res[0]['id'])->toBe('20V123')->and($res[0]['date'])->toBe('2027-01-05')->and($res[0]['park_outside'])->toBeTrue();

    $bare = $owner->vehicles()->create(['name' => 'Mystery']);
    $this->actingAs($owner)->getJson("/vehicles/{$bare->id}/recalls")->assertUnprocessable();

    $other = createAdminUser();
    $this->actingAs($other)->getJson("/vehicles/{$v->id}/recalls")->assertForbidden();
    $kid = User::factory()->create();
    $kid->assignRole('child');
    FamilyMember::factory()->create(['user_id' => $owner->id, 'linked_user_id' => $kid->id]);
    $this->actingAs($kid)->getJson("/vehicles/{$v->id}/recalls")->assertForbidden();
});

test('the Monday check alerts every parent once per new recall, and ignores outages', function () {
    Carbon::setTestNow('2027-03-01 09:00:00'); // a Monday
    Notification::fake();
    $reply = ['body' => recallRows(), 'status' => 200];
    Http::fake(function () use (&$reply) {
        return Http::response($reply['body'], $reply['status']);
    });
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'UTC', 'email_verified_at' => now()])->save();
    $parent = User::factory()->create(['email_verified_at' => now()]);
    $parent->assignRole('parent');
    FamilyMember::factory()->create(['user_id' => $owner->id, 'linked_user_id' => $parent->id]);
    $v = $owner->vehicles()->create(['name' => 'Accord', 'make' => 'Honda', 'model' => 'Accord', 'year' => 2003]);

    // First look: only the recall from the last year alerts; the 2019 one is recorded quietly.
    $this->artisan('vehicles:recalls')->expectsOutputToContain('Sent 2')->assertSuccessful();
    Notification::assertSentTo($owner, PushAlert::class, fn ($n) => $n->title === 'Safety recall for Accord' && $n->body === 'AIR BAGS');
    Notification::assertSentTo($parent, PushAlert::class);
    expect($v->fresh()->recalls_seen)->toBe(['20V123', '19V001'])->and($v->fresh()->recalls_checked_at)->not->toBeNull();

    // Same recalls next week: nothing new, nobody pinged.
    Cache::flush();
    $this->artisan('vehicles:recalls')->expectsOutputToContain('Sent 0')->assertSuccessful();

    // A brand-new campaign alerts again.
    Cache::flush();
    $more = recallRows();
    $more['results'][] = ['NHTSACampaignNumber' => '22V999', 'ReportReceivedDate' => '01/02/2020', 'Component' => 'BRAKES', 'Summary' => 'x', 'Consequence' => 'y', 'Remedy' => 'z', 'parkOutSide' => false];
    $reply = ['body' => $more, 'status' => 200];
    $this->artisan('vehicles:recalls')->expectsOutputToContain('Sent 2')->assertSuccessful(); // later checks alert on any new campaign, however old

    // An outage skips the vehicle without error, and doesn't mark anything as seen.
    Cache::flush();
    $before = $v->fresh()->recalls_seen;
    $reply = ['body' => 'down', 'status' => 500];
    $this->artisan('vehicles:recalls')->expectsOutputToContain('Sent 0')->assertSuccessful();
    expect($v->fresh()->recalls_seen)->toBe($before);

    // Tuesday is not the day.
    Carbon::setTestNow('2027-03-02 09:00:00');
    Cache::flush();
    $reply = ['body' => $more, 'status' => 200];
    $this->artisan('vehicles:recalls')->expectsOutputToContain('Sent 0')->assertSuccessful();
    Carbon::setTestNow();
});

test('the VIN validator', function () {
    expect(VehicleLookup::validVin(GOOD_VIN))->toBeTrue()->and(VehicleLookup::validVin(strtolower(GOOD_VIN)))->toBeTrue()
        ->and(VehicleLookup::validVin('12345'))->toBeFalse()->and(VehicleLookup::validVin('1HGCM82633A00435O'))->toBeFalse();
});
