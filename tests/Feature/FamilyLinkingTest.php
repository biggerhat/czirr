<?php

use App\Models\FamilyMember;
use App\Models\User;

function inviteToken(User $owner): string
{
    return basename(test()->actingAs($owner)->postJson('/family/invites', ['name' => 'Pat', 'role' => 'child'])->assertCreated()->json('url'));
}

test('other accounts are neither listed nor linkable', function () {
    $owner = createAdminUser();
    $stranger = User::factory()->create();
    $member = FamilyMember::factory()->create(['user_id' => $owner->id, 'linked_user_id' => null]);

    $this->actingAs($owner)->get('/family')->assertInertia(fn ($p) => $p->has('linkableUsers', 0));
    $this->postJson('/family', ['name' => 'X', 'role' => 'child', 'color' => 'blue', 'linked_user_id' => $stranger->id])
        ->assertStatus(422)->assertJsonValidationErrors('linked_user_id');
    $this->putJson("/family/{$member->id}", ['name' => 'X', 'role' => 'child', 'color' => 'blue', 'linked_user_id' => $stranger->id])
        ->assertStatus(422);
    expect(FamilyMember::where('linked_user_id', $stranger->id)->exists())->toBeFalse();
});

test('someone who accepted the invite can be unlinked and linked again', function () {
    $owner = createAdminUser();
    $token = inviteToken($owner);
    $joiner = User::factory()->create();
    $this->actingAs($joiner)->post("/invite/{$token}/accept")->assertRedirect('/dashboard');
    $member = FamilyMember::where('linked_user_id', $joiner->id)->firstOrFail();
    $body = ['name' => 'Pat', 'role' => 'child', 'color' => 'blue'];

    $this->actingAs($owner)->putJson("/family/{$member->id}", [...$body, 'linked_user_id' => $joiner->id])->assertOk();
    $this->putJson("/family/{$member->id}", [...$body, 'linked_user_id' => null])->assertOk();
    $this->get('/family')->assertInertia(fn ($p) => $p->has('linkableUsers', 1)->where('linkableUsers.0.id', $joiner->id));
    $this->putJson("/family/{$member->id}", [...$body, 'linked_user_id' => $joiner->id])->assertOk();
});

test('an account with only its own self entry can accept an invite, one with things of its own cannot', function () {
    $owner = createAdminUser();

    $looked = User::factory()->create();
    $this->actingAs($looked)->get('/family')->assertOk(); // makes the self entry and the parent role
    $token = inviteToken($owner);
    $this->actingAs($looked)->post("/invite/{$token}/accept")->assertRedirect('/dashboard');
    $looked = $looked->fresh();
    expect($looked->familyOwnerId())->toBe($owner->id)
        ->and($looked->getRoleNames()->all())->toBe(['child'])
        ->and(FamilyMember::where('user_id', $looked->id)->count())->toBe(0);

    $busy = User::factory()->create();
    $this->actingAs($busy)->get('/family');
    $busy->chores()->create(['name' => 'Dishes', 'points' => 1, 'frequency' => 'daily']);
    $token = inviteToken($owner);
    $this->actingAs($busy)->post("/invite/{$token}/accept")->assertSessionHas('error');
    expect($busy->fresh()->familyOwnerId())->toBe($busy->id);
});

test('an owner cannot accept their own invite', function () {
    createAdminUser(); // seeds the roles
    $owner = User::factory()->create();
    $owner->assignRole('parent');
    FamilyMember::factory()->create(['user_id' => $owner->id, 'linked_user_id' => $owner->id]);
    [, $token] = \App\Models\FamilyInvite::issue(['user_id' => $owner->id, 'created_by' => $owner->id, 'role' => 'child']);

    $this->actingAs($owner)->post("/invite/{$token}/accept")->assertSessionHas('error');
    expect(FamilyMember::where('user_id', $owner->id)->count())->toBe(1)
        ->and($owner->fresh()->getRoleNames()->all())->toBe(['parent']);
});
