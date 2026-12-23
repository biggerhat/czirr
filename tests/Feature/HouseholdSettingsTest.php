<?php

use App\Models\FamilyMember;
use App\Models\User;

test('household settings open for people who can edit the family', function () {
    $owner = createAdminUser();
    $this->actingAs($owner)->get('/settings/household')
        ->assertOk()
        ->assertInertia(fn ($p) => $p->component('settings/Household'));
});

test('household settings are refused to people who cannot edit the family', function () {
    $owner = createAdminUser();
    $kid = User::factory()->create();
    $kid->assignRole('child');
    FamilyMember::factory()->create(['user_id' => $owner->id, 'linked_user_id' => $kid->id]);

    $this->actingAs($kid)->get('/settings/household')->assertForbidden();
});
