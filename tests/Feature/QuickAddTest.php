<?php

use App\Models\FamilyList;

test('quick add offers the lists this person can see, and nothing from other families', function () {
    $user = createAdminUser();
    $mine = FamilyList::factory()->create(['user_id' => $user->id, 'name' => 'Groceries']);
    $other = createAdminUser();
    FamilyList::factory()->create(['user_id' => $other->id, 'name' => 'Not ours']);

    $this->actingAs($user)->getJson('/quick-add/options')->assertOk()
        ->assertJsonPath('lists.0.id', $mine->id)->assertJsonCount(1, 'lists');
});

test('people who cannot edit lists get no list choices', function () {
    \Spatie\Permission\Models\Role::findOrCreate('viewonly', 'web');
    $viewer = createUserWithRole('viewonly');

    $this->actingAs($viewer)->getJson('/quick-add/options')->assertOk()->assertJsonCount(0, 'lists');
});
