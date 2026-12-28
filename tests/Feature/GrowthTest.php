<?php

use App\Models\FamilyMember;
use App\Models\GrowthMeasurement;
use App\Services\GrowthReference;
use Illuminate\Support\Carbon;

function growthKid($owner, array $attrs = []): FamilyMember
{
    return FamilyMember::factory()->create([
        'user_id' => $owner->id, 'name' => 'Sam', 'birthdate' => '2016-06-01', 'sex' => 'male', ...$attrs,
    ]);
}

beforeEach(fn () => Carbon::setTestNow('2026-06-15 12:00:00'));
afterEach(fn () => Carbon::setTestNow());

test('percentiles follow the CDC reference', function () {
    $ref = new GrowthReference;

    // The median boy at 10 years is ~138.6 cm → right around the 50th percentile.
    $mid = $ref->compare('height', 'male', 120, 138.6);
    expect($mid['pct'])->toBeBetween(49, 51)->and($mid['median'])->toBeBetween(138, 139);

    // Same measurement is "taller than average" for a girl of 9, "shorter" for a boy of 12.
    expect($ref->compare('height', 'female', 108, 138.6)['pct'])->toBeGreaterThan(75)
        ->and($ref->compare('height', 'male', 144, 138.6)['pct'])->toBeLessThan(25);

    // Infant tables below 2 years, nothing for BMI that young or for adults.
    expect($ref->compare('weight', 'male', 6, 7.9)['pct'])->toBeBetween(49, 51)
        ->and($ref->compare('bmi', 'male', 12, 16))->toBeNull()
        ->and($ref->compare('head', 'female', 12, 45))->not->toBeNull()
        ->and($ref->compare('height', 'male', 300, 180))->toBeNull()
        ->and($ref->compare('height', 'unknown', 120, 138))->toBeNull();

    expect($ref->curve('height', 'male'))->toHaveCount(241);
});

test('measurements are saved metric and carry age, bmi and percentiles', function () {
    $owner = createAdminUser();
    $kid = growthKid($owner);

    $res = $this->actingAs($owner)->postJson('/growth', [
        'family_member_id' => $kid->id, 'measured_on' => '2026-06-01', 'height_cm' => 138.6, 'weight_kg' => 32,
    ])->assertCreated();

    $res->assertJsonPath('bmi', 16.7)
        ->assertJsonStructure(['ref' => ['height' => ['pct', 'median'], 'weight', 'bmi']]);

    expect($res->json('age_months'))->toBeBetween(119.9, 120.1);
    expect(GrowthMeasurement::first())->user_id->toBe($owner->id)->family_member_id->toBe($kid->id);
});

test('a measurement needs a value and a sensible date', function () {
    $owner = createAdminUser();
    $kid = growthKid($owner);
    $post = fn (array $d) => $this->actingAs($owner)->postJson('/growth', ['family_member_id' => $kid->id, 'measured_on' => '2026-06-01', ...$d]);

    $post([])->assertUnprocessable()->assertJsonValidationErrors('height_cm');
    $post(['height_cm' => 5])->assertUnprocessable();
    $post(['height_cm' => 120, 'measured_on' => '2026-06-20'])->assertUnprocessable();   // future
    $post(['height_cm' => 120, 'measured_on' => '2015-01-01'])->assertUnprocessable();   // before birth
    $post(['weight_kg' => 30])->assertCreated();                                          // weight alone is fine
});

test('other families are walled off', function () {
    $owner = createAdminUser();
    $other = createAdminUser();
    $theirKid = growthKid($other);
    $mine = $owner->growthMeasurements()->create([
        'family_member_id' => growthKid($owner)->id, 'measured_on' => '2026-06-01', 'height_cm' => 130,
    ]);

    $this->actingAs($owner)->postJson('/growth', ['family_member_id' => $theirKid->id, 'measured_on' => '2026-06-01', 'height_cm' => 100])
        ->assertUnprocessable();
    $this->actingAs($other)->putJson("/growth/{$mine->id}", ['measured_on' => '2026-06-01', 'height_cm' => 1])->assertForbidden();
    $this->actingAs($other)->deleteJson("/growth/{$mine->id}")->assertForbidden();
    $this->actingAs($other)->patchJson("/growth/members/{$mine->family_member_id}", ['sex' => 'male'])->assertForbidden();
});

test('edit and delete work for the family', function () {
    $owner = createAdminUser();
    $m = $owner->growthMeasurements()->create([
        'family_member_id' => growthKid($owner)->id, 'measured_on' => '2026-06-01', 'height_cm' => 130,
    ]);

    $this->actingAs($owner)->putJson("/growth/{$m->id}", ['measured_on' => '2026-06-02', 'height_cm' => 131.5])
        ->assertOk()->assertJsonPath('height_cm', 131.5);
    $this->actingAs($owner)->deleteJson("/growth/{$m->id}")->assertNoContent();
    expect(GrowthMeasurement::count())->toBe(0);
});

test('kids cannot see or record measurements', function () {
    $kid = createUserWithRole('child');
    $this->actingAs($kid)->get('/growth')->assertForbidden();
    $this->actingAs($kid)->postJson('/growth', ['measured_on' => '2026-06-01', 'height_cm' => 100])->assertForbidden();
});

test('birth date and sex can be set from the growth page', function () {
    $owner = createAdminUser();
    $member = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Pat']);

    $this->actingAs($owner)->patchJson("/growth/members/{$member->id}", ['birthdate' => '2020-02-02', 'sex' => 'female'])
        ->assertOk()->assertJson(['birthdate' => '2020-02-02', 'sex' => 'female']);
    $this->actingAs($owner)->patchJson("/growth/members/{$member->id}", ['birthdate' => '2030-01-01'])->assertUnprocessable();
    $this->actingAs($owner)->patchJson("/growth/members/{$member->id}", ['sex' => 'x'])->assertUnprocessable();
});

test('the page ships curves only once birth date and sex are known', function () {
    $owner = createAdminUser();
    $kid = growthKid($owner);
    $owner->growthMeasurements()->create(['family_member_id' => $kid->id, 'measured_on' => '2026-06-01', 'height_cm' => 138.6]);

    $this->actingAs($owner)->get("/growth?member={$kid->id}")->assertInertia(fn ($p) => $p
        ->component('growth/Index')
        ->where('selectedId', $kid->id)
        ->has('measurements', 1)
        ->has('curves.height', 241)
        ->where('can.create', true));
});

test('without a birth date there are no curves', function () {
    $owner = createAdminUser();
    $member = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Pat']);

    $this->actingAs($owner)->get("/growth?member={$member->id}")->assertInertia(fn ($p) => $p
        ->where('curves', null)->where('ageMonths', null));
});
