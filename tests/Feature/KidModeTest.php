<?php

use App\Models\FamilyMember;
use App\Models\User;

function kidModeFamily(): array
{
    $parent = createAdminUser();
    $kidUser = User::factory()->create();
    $kidUser->assignRole('child');
    $member = FamilyMember::factory()->create([
        'user_id' => $parent->id, 'linked_user_id' => $kidUser->id, 'role' => 'child',
    ]);

    return [$parent, $kidUser, $member];
}

test('children are in kid mode and land on My Day instead of the dashboard', function () {
    [, $kid] = kidModeFamily();

    $this->actingAs($kid)->get('/dashboard')->assertRedirect('/my-day');
    $this->actingAs($kid)->get('/my-day')->assertInertia(fn ($p) => $p->where('kidMode', true));
});

test('parents keep the full dashboard and are not in kid mode', function () {
    [$parent] = kidModeFamily();

    $this->actingAs($parent)->get('/dashboard')->assertOk()->assertInertia(fn ($p) => $p->where('kidMode', false));
});

test('giving a teen a different role switches kid mode off', function () {
    [, $kid] = kidModeFamily();
    $kid->syncRoles(['parent']);

    $this->actingAs($kid)->get('/dashboard')->assertOk();
});
