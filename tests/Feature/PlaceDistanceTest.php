<?php

use App\Models\User;
use App\Support\Distance;
use Illuminate\Support\Facades\Http;

test('the straight-line distance is right and the drive time is a rough estimate', function () {
    // Washington DC to New York City is about 204 straight-line miles.
    expect(Distance::miles(38.9072, -77.0369, 40.7128, -74.0060))->toBeGreaterThan(200)->toBeLessThan(208);

    $near = Distance::between(38.9, -77.04, 38.92, -77.04);
    expect($near['miles'])->toBe(1.4)->and($near['walkable'])->toBeFalse()->and($near['minutes'])->toBe(4); // 1.4 * 1.3 road / 30 mph

    // A long trip is hours, not days: 683 straight miles is far more than 30 mph would suggest.
    $far = Distance::between(38.9, -77.04, 39.9, -89.65);
    expect($far['miles'])->toBeGreaterThan(600)->and($far['minutes'])->toBeLessThan(1000)->toBeGreaterThan(600);

    $door = Distance::between(38.9, -77.04, 38.9, -77.041);
    expect($door['walkable'])->toBeTrue();
});

test('a checked address stores its coordinates, and the place shows how far it is from home', function () {
    $owner = createAdminUser();
    $this->actingAs($owner)->putJson('/places/home', ['address' => '1 Home St, Springfield, IL 62701', 'lat' => 39.80, 'lon' => -89.65])->assertOk();

    $id = $this->postJson('/places', ['name' => 'Lakeside', 'category' => 'park', 'status' => 'want', 'address' => '5 Lake Rd, Springfield, IL 62702', 'lat' => 39.90, 'lon' => -89.65])
        ->assertCreated()->json('id');
    $this->postJson('/places', ['name' => 'No address yet', 'category' => 'park', 'status' => 'want'])->assertCreated();

    $this->get('/places')->assertInertia(fn ($p) => $p
        ->where('home.address', '1 Home St, Springfield, IL 62701')
        ->where('places.0.name', 'Lakeside')->where('places.0.distance.miles', 6.9)
        ->where('places.1.distance', null));
    $this->get("/places/{$id}")->assertInertia(fn ($p) => $p->where('place.distance.miles', 6.9)->where('place.lat', 39.9));
});

test('without a home address there is no distance, and coordinates must come as a pair', function () {
    $owner = createAdminUser();
    $this->actingAs($owner);
    $this->postJson('/places', ['name' => 'Half', 'category' => 'park', 'status' => 'want', 'lat' => 39.9])->assertUnprocessable();
    $this->postJson('/places', ['name' => 'Far', 'category' => 'park', 'status' => 'want', 'lat' => 123, 'lon' => 5])->assertUnprocessable();
    $this->postJson('/places', ['name' => 'Ok', 'category' => 'park', 'status' => 'want', 'lat' => 39.9, 'lon' => -89.6])->assertCreated();

    $this->get('/places')->assertInertia(fn ($p) => $p->where('home.address', null)->where('places.0.distance', null));
});

test('only people who can edit the family set the home address, and it belongs to one family', function () {
    $owner = createAdminUser();
    $kid = User::factory()->create();
    $kid->assignRole('child');
    $owner->familyMembers()->create(['name' => 'Sam', 'linked_user_id' => $kid->id]);

    $this->actingAs($kid)->putJson('/places/home', ['address' => 'x', 'lat' => 1, 'lon' => 1])->assertForbidden();
    $this->actingAs($owner)->putJson('/places/home', ['address' => '1 Home St', 'lat' => 39.8, 'lon' => -89.6])->assertOk();
    $this->actingAs($owner)->putJson('/places/home', ['address' => '1 Home St', 'lat' => 99, 'lon' => -89.6])->assertUnprocessable();

    // A linked parent sees the owner's home distances (a child can't open Places); another family sees none.
    $this->actingAs($kid)->get('/places')->assertForbidden();
    $other = User::factory()->create();
    $other->assignRole('parent');
    $owner->familyMembers()->create(['name' => 'Alex', 'linked_user_id' => $other->id]);
    $this->actingAs($other)->get('/places')->assertInertia(fn ($p) => $p->where('home.address', '1 Home St'));
    $this->actingAs(createAdminUser())->get('/places')->assertInertia(fn ($p) => $p->where('home.address', null));

    $this->actingAs($owner)->deleteJson('/places/home')->assertNoContent();
    expect($owner->fresh()->home_lat)->toBeNull();
});

test('the address check now returns coordinates', function () {
    Http::fake(['geocoding.geo.census.gov/*' => Http::response(['result' => ['addressMatches' => [[
        'matchedAddress' => '4600 SILVER HILL RD, WASHINGTON, DC, 20233',
        'coordinates' => ['x' => -76.92836638093, 'y' => 38.84505589808],
        'addressComponents' => ['city' => 'WASHINGTON', 'state' => 'DC', 'zip' => '20233'],
    ]]]])]);

    $this->actingAs(createAdminUser())->getJson('/address/check?q='.urlencode('4600 Silver Hill Rd Washington DC'))
        ->assertOk()->assertJsonPath('matches.0.lat', 38.845056)->assertJsonPath('matches.0.lon', -76.928366);
});
