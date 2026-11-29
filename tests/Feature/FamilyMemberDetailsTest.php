<?php

use App\Models\Event;
use App\Models\FamilyMember;

test('birth date and sex can be set when adding a member, and create the birthday event', function () {
    $owner = createAdminUser();

    $res = $this->actingAs($owner)->postJson('/family', [
        'name' => 'Sam', 'role' => 'child', 'color' => 'blue', 'birthdate' => '2016-03-10', 'sex' => 'male',
    ])->assertCreated();

    $member = FamilyMember::find($res->json('id'));
    expect($member->birthdate->toDateString())->toBe('2016-03-10')->and($member->sex)->toBe('male');
    expect(Event::where('family_member_id', $member->id)->where('title', "Sam's Birthday")->exists())->toBeTrue();
});

test('details can be edited and cleared, and a plain update leaves them alone', function () {
    $owner = createAdminUser();
    $m = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Pat', 'nickname' => null, 'birthdate' => '2020-02-02', 'sex' => 'female']);
    $base = ['name' => 'Pat', 'role' => 'child', 'color' => 'blue'];

    $this->actingAs($owner)->putJson("/family/{$m->id}", $base)->assertOk();            // no keys sent → untouched
    expect($m->fresh()->birthdate->toDateString())->toBe('2020-02-02');

    $this->actingAs($owner)->putJson("/family/{$m->id}", [...$base, 'birthdate' => null, 'sex' => null])->assertOk();
    expect($m->fresh()->birthdate)->toBeNull()->and($m->fresh()->sex)->toBeNull();
    expect(Event::where('family_member_id', $m->id)->exists())->toBeFalse();
});

test('invalid dates and sex are rejected', function () {
    $owner = createAdminUser();
    $base = ['name' => 'X', 'role' => 'child', 'color' => 'blue'];

    $this->actingAs($owner)->postJson('/family', [...$base, 'birthdate' => '2999-01-01'])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/family', [...$base, 'birthdate' => '1800-01-01'])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/family', [...$base, 'sex' => 'robot'])->assertUnprocessable();
});
