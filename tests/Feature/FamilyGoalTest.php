<?php

use App\Models\Chore;
use App\Models\ChoreAssignment;
use App\Models\ChoreCompletion;
use App\Models\FamilyGoal;
use App\Models\FamilyMember;
use App\Notifications\PushAlert;
use Illuminate\Support\Facades\Notification;

function goalFixture(): array
{
    $user = createAdminUser();
    $member = FamilyMember::where('user_id', $user->id)->first();
    $chore = Chore::factory()->create(['user_id' => $user->id, 'points' => 10]);
    $assignment = ChoreAssignment::factory()->create(['chore_id' => $chore->id, 'family_member_id' => $member->id, 'day_of_week' => 1]);

    return [$user, $member, $assignment];
}

test('a parent sets a goal and progress counts points since it started', function () {
    [$user, $member, $assignment] = goalFixture();

    $this->actingAs($user)->postJson('/family-goals', ['title' => 'Pizza night', 'target_points' => 30, 'reward' => 'Pizza'])
        ->assertCreated()->assertJson(['points' => 0, 'percent' => 0, 'done' => false]);

    // Points from before the goal started don't count.
    ChoreCompletion::create(['chore_assignment_id' => $assignment->id, 'family_member_id' => $member->id,
        'completed_date' => now()->subDays(3)->toDateString(), 'points_earned' => 99, 'status' => 'approved']);
    $this->actingAs($user)->postJson('/chore-completions/toggle', ['chore_assignment_id' => $assignment->id, 'date' => now()->toDateString()])->assertOk();

    $this->actingAs($user)->get('/rewards')->assertInertia(fn ($p) => $p->where('goal.points', 10)->where('goal.percent', 33)->where('goal.done', false));
});

test('reaching the target completes the goal once and tells the family', function () {
    Notification::fake();
    [$user, $member, $assignment] = goalFixture();
    $goal = new FamilyGoal(['title' => 'Zoo', 'target_points' => 10, 'starts_on' => now()->toDateString()]);
    $goal->user_id = $user->id;
    $goal->save();

    $this->actingAs($user)->postJson('/chore-completions/toggle', ['chore_assignment_id' => $assignment->id, 'date' => now()->toDateString()])->assertOk();

    expect($goal->fresh()->completed_at)->not->toBeNull();
    Notification::assertSentTo($user, PushAlert::class, fn ($n) => str_contains($n->title, 'Zoo'));
    Notification::assertSentToTimes($user, PushAlert::class, 1);

    // Running the check again never announces it twice.
    app(\App\Services\FamilyGoalService::class)->check($user->id);
    Notification::assertSentToTimes($user, PushAlert::class, 1);
});

test('pending (unapproved) points do not count until approved', function () {
    [$user, $member, $assignment] = goalFixture();
    $goal = new FamilyGoal(['title' => 'Zoo', 'target_points' => 10, 'starts_on' => now()->toDateString()]);
    $goal->user_id = $user->id;
    $goal->save();
    $pending = ChoreCompletion::create(['chore_assignment_id' => $assignment->id, 'family_member_id' => $member->id,
        'completed_date' => now()->toDateString(), 'points_earned' => 10, 'status' => 'pending']);

    expect(app(\App\Services\FamilyGoalService::class)->check($user->id))->toBe(0);

    $this->actingAs($user)->patchJson("/chore-completions/{$pending->id}", ['status' => 'approved'])->assertOk();
    expect($goal->fresh()->completed_at)->not->toBeNull();
});

test('kids can see the goal but only parents manage it, and other families are separate', function () {
    $kid = createUserWithRole('child');
    $this->actingAs($kid)->postJson('/family-goals', ['title' => 'x', 'target_points' => 5])->assertForbidden();

    $admin = createAdminUser();
    $other = new FamilyGoal(['title' => 'Theirs', 'target_points' => 5, 'starts_on' => now()->toDateString()]);
    $other->user_id = createAdminUser()->id;
    $other->save();
    $this->actingAs($admin)->deleteJson("/family-goals/{$other->id}")->assertForbidden();
    $this->actingAs($admin)->get('/rewards')->assertInertia(fn ($p) => $p->where('goal', null));
});
