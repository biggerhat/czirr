<?php

use App\Models\FamilyMember;
use App\Models\User;

test('the emergency sheet gathers the cheat sheet, medicines, pets and paper titles', function () {
    $owner = createAdminUser();
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null, 'birthdate' => now()->subYears(7)->toDateString()]);
    $owner->medications()->create(['family_member_id' => $kid->id, 'name' => 'Inhaler', 'dose' => '2 puffs', 'times' => ['08:00'], 'starts_on' => '2026-01-01']);
    $owner->pets()->create(['name' => 'Biscuit', 'species' => 'dog', 'vet_name' => 'Dr Paws', 'vet_phone' => '555-0100']);
    $owner->familyDocuments()->create(['title' => 'Passport', 'category' => 'identity']);
    $owner->familyInfoEntries()->create(['section' => 'medical', 'label' => 'Sam', 'value' => 'Peanut allergy', 'is_secret' => false]);
    $owner->familyInfoEntries()->create(['section' => 'home', 'label' => 'Door code', 'value' => '1234', 'is_secret' => true]);

    $this->actingAs($owner)->get('/emergency')->assertOk()->assertInertia(fn ($p) => $p
        ->component('emergency/Show')
        ->where('people.0.medications.0', fn ($m) => str_contains($m, 'Inhaler'))
        ->where('pets.0.name', 'Biscuit')
        ->where('papers.0.title', 'Passport')
        ->has('sections', 1) // the private line is left out by default
        ->where('secrets', false));

    $this->actingAs($owner)->get('/emergency?secrets=1')->assertInertia(fn ($p) => $p->has('sections', 2)->where('secrets', true));
});

test('a kid, who cannot open the family cheat sheet, cannot open the emergency sheet either', function () {
    $owner = createAdminUser();
    $kid = User::factory()->create();
    $kid->assignRole('child');
    FamilyMember::factory()->create(['user_id' => $owner->id, 'linked_user_id' => $kid->id]);

    $this->actingAs($kid)->get('/emergency?secrets=1')->assertForbidden();
});

test("another family's sheet never leaks in", function () {
    $a = createAdminUser();
    $b = createAdminUser();
    $a->familyInfoEntries()->create(['section' => 'medical', 'label' => 'Secret kid', 'value' => 'x', 'is_secret' => false]);

    $this->actingAs($b)->get('/emergency')->assertInertia(fn ($p) => $p->has('sections', 0));
});
