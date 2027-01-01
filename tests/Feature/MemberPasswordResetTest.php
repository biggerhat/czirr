<?php

use App\Models\FamilyInvite;
use App\Models\FamilyMember;
use App\Models\User;
use App\Notifications\PushAlert;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

function resetFamily(): array
{
    $kid = createUserWithRole('child');
    $owner = $kid->familyOwner();
    $owner->assignRole('admin');

    return [$owner, $kid, $kid->myFamilyMember()];
}

function resetBody(array $with = []): array
{
    return [...['password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass', 'current_password' => 'password'], ...$with];
}

test('a family admin sets a new password, ends the sessions and tells the person', function () {
    Notification::fake();
    [$owner, $kid, $member] = resetFamily();
    DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $kid->id, 'payload' => '', 'last_activity' => time()]);
    $remember = $kid->remember_token;

    $this->actingAs($owner)->putJson("/family/{$member->id}/password", resetBody())->assertNoContent();

    $kid->refresh();
    expect(Hash::check('brand-new-pass', $kid->password))->toBeTrue()
        ->and($kid->remember_token)->not->toBe($remember)
        ->and(DB::table('sessions')->where('user_id', $kid->id)->count())->toBe(0);
    Notification::assertSentTo($kid, PushAlert::class);
    $this->get('/family')->assertInertia(fn ($p) => $p->where('familyMembers', fn ($list) => collect($list)->firstWhere('id', $member->id)['can_reset_password'] === true));
});

test('the admin has to give their own password', function () {
    [$owner, $kid, $member] = resetFamily();
    $before = $kid->password;

    $this->actingAs($owner)->putJson("/family/{$member->id}/password", resetBody(['current_password' => 'nope']))->assertStatus(422);
    $this->actingAs($owner)->putJson("/family/{$member->id}/password", resetBody(['password_confirmation' => 'different']))->assertStatus(422);
    expect($kid->refresh()->password)->toBe($before);
});

test('only a family admin may, and never for the owner or themself', function () {
    [$owner, $kid, $member] = resetFamily();
    $parent = User::factory()->create();
    $parent->assignRole('parent');
    $parentMember = FamilyMember::factory()->create(['user_id' => $owner->id, 'linked_user_id' => $parent->id]);
    $ownerMember = FamilyMember::where('user_id', $owner->id)->where('linked_user_id', $owner->id)->firstOrFail();

    $this->actingAs($kid)->putJson("/family/{$parentMember->id}/password", resetBody())->assertForbidden();
    $this->actingAs($parent)->putJson("/family/{$member->id}/password", resetBody())->assertForbidden();
    $this->actingAs($owner)->putJson("/family/{$ownerMember->id}/password", resetBody())->assertForbidden();
    $parent->syncRoles(['admin']);
    $this->actingAs($parent)->putJson("/family/{$ownerMember->id}/password", resetBody())->assertForbidden();
    $this->actingAs($parent)->putJson("/family/{$member->id}/password", resetBody())->assertNoContent();
});

test('linking a stranger who has their own family does not hand over their password', function () {
    [$owner] = resetFamily();
    $stranger = User::factory()->create();
    FamilyMember::factory()->create(['user_id' => $stranger->id, 'linked_user_id' => $stranger->id]);
    $linked = FamilyMember::factory()->create(['user_id' => $owner->id, 'linked_user_id' => $stranger->id]);
    $before = $stranger->password;

    $this->actingAs($owner)->putJson("/family/{$linked->id}/password", resetBody())->assertForbidden();
    expect($stranger->refresh()->password)->toBe($before);

    // The same login is fine once it has joined through this family's invite.
    [$invite] = FamilyInvite::issue(['user_id' => $owner->id, 'created_by' => $owner->id, 'role' => 'parent']);
    $invite->update(['accepted_at' => now(), 'accepted_by' => $stranger->id]);
    $this->actingAs($owner)->putJson("/family/{$linked->id}/password", resetBody())->assertNoContent();
});

test("another family's member cannot be reset", function () {
    [, $kid, $member] = resetFamily();
    $other = createAdminUser();
    $other->assignRole('admin');

    $this->actingAs($other)->putJson("/family/{$member->id}/password", resetBody())->assertForbidden();
});
