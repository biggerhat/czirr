<?php

use App\Models\Chore;
use App\Models\ChoreAssignment;
use App\Models\ChoreCompletion;
use App\Models\FamilyMember;

test('year in review summarises the year and stays inside the family', function () {
    $user = createAdminUser();
    $other = createAdminUser();
    $year = now()->year;

    $member = FamilyMember::factory()->create(['user_id' => $user->id, 'name' => 'Sam']);
    $chore = Chore::factory()->create(['user_id' => $user->id]);
    $assignment = ChoreAssignment::factory()->create(['chore_id' => $chore->id, 'family_member_id' => $member->id]);
    ChoreCompletion::factory()->create(['chore_assignment_id' => $assignment->id, 'family_member_id' => $member->id, 'completed_date' => "$year-02-02", 'points_earned' => 5]);

    $theirs = FamilyMember::factory()->create(['user_id' => $other->id, 'name' => 'Other']);
    $theirChore = Chore::factory()->create(['user_id' => $other->id]);
    $theirAssignment = ChoreAssignment::factory()->create(['chore_id' => $theirChore->id, 'family_member_id' => $theirs->id]);
    ChoreCompletion::factory()->create(['chore_assignment_id' => $theirAssignment->id, 'family_member_id' => $theirs->id, 'completed_date' => "$year-02-03", 'points_earned' => 9]);

    $this->actingAs($user)->get('/year-in-review')->assertOk()->assertInertia(fn ($p) => $p
        ->component('YearInReview')->where('year', $year)
        ->where('chores.completed', 1)->where('chores.points', 5)->where('chores.leaders.0.name', 'Sam')
        ->has('gallery')->has('meals')->has('events'));

    $this->actingAs($user)->get('/year-in-review?year=1900')->assertOk()->assertInertia(fn ($p) => $p->where('year', 2000));
});
