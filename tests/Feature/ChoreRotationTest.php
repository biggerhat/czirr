<?php

use App\Models\Chore;
use App\Models\ChoreAssignment;
use App\Models\ChoreAssignmentHolder;
use App\Models\ChoreCompletion;
use App\Models\FamilyMember;
use App\Models\User;
use App\Notifications\PushAlert;
use App\Services\ChoreRotationService;
use App\Services\ChoreScoreService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Notification;

/** A rotating chore "Dishes" with a three-person pool and assignments on Mon (a) and Tue (b). */
function rotatingChore(User $owner, ?array $members = null): array
{
    $members ??= collect(['Ann', 'Ben', 'Cy'])->map(fn ($n) => FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => $n]))->all();
    $chore = Chore::factory()->create(['user_id' => $owner->id, 'name' => 'Dishes']);
    $chore->rotates_weekly = true;
    $chore->last_rotated_on = '2026-11-23'; // the Monday of the previous week
    $chore->save();
    $chore->rotationMembers()->sync(collect($members)->values()->mapWithKeys(fn ($m, $i) => [$m->id => ['position' => $i]])->all());
    $mon = ChoreAssignment::factory()->create(['chore_id' => $chore->id, 'family_member_id' => $members[0]->id, 'day_of_week' => 1]);
    $tue = ChoreAssignment::factory()->create(['chore_id' => $chore->id, 'family_member_id' => $members[1]->id, 'day_of_week' => 2]);

    return [$chore, $members, $mon, $tue];
}

test('each week the whole group shifts one place along the pool, keeping the same rows', function () {
    $owner = createAdminUser();
    [$chore, [$ann, $ben, $cy], $mon, $tue] = rotatingChore($owner);

    $monday = Carbon::parse('2026-11-30 09:00:00', 'UTC');
    expect(app(ChoreRotationService::class)->rotateDue($monday))->toBe(1);

    expect($mon->fresh()->family_member_id)->toBe($ben->id)   // Ann → Ben
        ->and($tue->fresh()->family_member_id)->toBe($cy->id) // Ben → Cy
        ->and($mon->fresh()->day_of_week)->toBe(1)
        ->and($tue->fresh()->day_of_week)->toBe(2)
        ->and($chore->fresh()->last_rotated_on->toDateString())->toBe('2026-11-30')
        ->and(ChoreAssignmentHolder::where('chore_assignment_id', $mon->id)->value('family_member_id'))->toBe($ann->id);

    // Once per week: later runs and other days that week do nothing…
    expect(app(ChoreRotationService::class)->rotateDue($monday->copy()->addHours(5)))->toBe(0)
        ->and(app(ChoreRotationService::class)->rotateDue($monday->copy()->addDays(3)))->toBe(0);
    expect($mon->fresh()->family_member_id)->toBe($ben->id);

    // …and the next Monday moves it on again (Cy wraps round to Ann).
    expect(app(ChoreRotationService::class)->rotateDue($monday->copy()->addWeek()))->toBe(1);
    expect($tue->fresh()->family_member_id)->toBe($ann->id)->and($mon->fresh()->family_member_id)->toBe($cy->id);
});

test('paused, inactive and too-small pools do not move anyone; people outside the pool stay put', function () {
    $owner = createAdminUser();
    [$chore, [$ann, $ben, $cy], $mon, $tue] = rotatingChore($owner);
    $outsider = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Dad']);
    $dad = ChoreAssignment::factory()->create(['chore_id' => $chore->id, 'family_member_id' => $outsider->id, 'day_of_week' => 3]);
    $monday = Carbon::parse('2026-11-30 09:00:00', 'UTC');

    $chore->update(['rotation_paused' => true]);
    expect(app(ChoreRotationService::class)->rotateDue($monday))->toBe(0);

    $chore->update(['rotation_paused' => false]);
    app(ChoreRotationService::class)->rotateDue($monday);
    expect($dad->fresh()->family_member_id)->toBe($outsider->id);

    $solo = Chore::factory()->create(['user_id' => $owner->id]);
    $solo->rotates_weekly = true;
    $solo->last_rotated_on = '2026-11-23';
    $solo->save();
    $solo->rotationMembers()->sync([$ann->id => ['position' => 0]]);
    $keep = ChoreAssignment::factory()->create(['chore_id' => $solo->id, 'family_member_id' => $ann->id, 'day_of_week' => 5]);
    app(ChoreRotationService::class)->rotateDue($monday->copy()->addWeek());
    expect($keep->fresh()->family_member_id)->toBe($ann->id);
});

test('"this week" follows the family timezone', function () {
    $owner = createAdminUser();
    $owner->update(['timezone' => 'Pacific/Auckland']); // already Monday there while still Sunday in UTC
    [, [, $ben], $mon] = rotatingChore($owner);

    app(ChoreRotationService::class)->rotateDue(Carbon::parse('2026-11-29 20:00:00', 'UTC')); // Mon 09:00 in Auckland
    expect($mon->fresh()->family_member_id)->toBe($ben->id);
});

test('the new holder is told, and linked members only', function () {
    Notification::fake();
    $owner = createAdminUser();
    $kid = User::factory()->create();
    $kid->assignRole('child');
    $ann = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Ann']);
    $ben = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Ben', 'linked_user_id' => $kid->id]);
    rotatingChore($owner, [$ann, $ben]);

    app(ChoreRotationService::class)->rotateDue(Carbon::parse('2026-11-30 09:00:00', 'UTC'));
    Notification::assertSentTo($kid, PushAlert::class, fn ($n) => str_contains($n->body, 'Dishes'));
    Notification::assertCount(1);
});

test('a streak survives a rotation: past days are judged by who held the chore then', function () {
    $owner = createAdminUser();
    $ann = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Ann']);
    $ben = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Ben']);
    $yesterday = Carbon::yesterday();
    $dow = $yesterday->dayOfWeek;

    // Dishes: Ann held it up to today, then it rotated to Ben. Trash: Ben held it, now Ann has it.
    $dishes = Chore::factory()->create(['user_id' => $owner->id]);
    $trash = Chore::factory()->create(['user_id' => $owner->id]);
    $dishesRow = ChoreAssignment::factory()->create(['chore_id' => $dishes->id, 'family_member_id' => $ben->id, 'day_of_week' => $dow]);
    $trashRow = ChoreAssignment::factory()->create(['chore_id' => $trash->id, 'family_member_id' => $ann->id, 'day_of_week' => $dow]);
    ChoreAssignmentHolder::create(['chore_assignment_id' => $dishesRow->id, 'family_member_id' => $ann->id, 'held_until' => today()->toDateString()]);
    ChoreAssignmentHolder::create(['chore_assignment_id' => $trashRow->id, 'family_member_id' => $ben->id, 'held_until' => today()->toDateString()]);

    // Yesterday each did what they were actually holding.
    ChoreCompletion::factory()->create(['chore_assignment_id' => $dishesRow->id, 'family_member_id' => $ann->id, 'completed_date' => $yesterday->toDateString()]);
    ChoreCompletion::factory()->create(['chore_assignment_id' => $trashRow->id, 'family_member_id' => $ben->id, 'completed_date' => $yesterday->toDateString()]);

    $service = app(ChoreScoreService::class);
    expect($service->getCurrentStreak($ann->id, $owner->id))->toBe(1)
        ->and($service->getCurrentStreak($ben->id, $owner->id))->toBe(1);

    // Without the hand-over records the same data would read as a broken streak for both.
    ChoreAssignmentHolder::query()->delete();
    expect($service->getCurrentStreak($ann->id, $owner->id))->toBe(0);
});

test('last week cannot be completed on a chore that has since rotated', function () {
    $owner = createAdminUser();
    [$chore, , $mon] = rotatingChore($owner);
    $chore->forceFill(['last_rotated_on' => today()->toDateString()])->save();

    $this->actingAs($owner)->postJson('/chore-completions/toggle', ['chore_assignment_id' => $mon->id, 'date' => today()->subDays(2)->toDateString()])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/chore-completions/toggle', ['chore_assignment_id' => $mon->id, 'date' => today()->toDateString()])->assertOk();
});

test('rotation is set up from the chores API: ordered pool, family-scoped, starts fresh from today', function () {
    $owner = createAdminUser();
    $a = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'A']);
    $b = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'B']);
    $stranger = FamilyMember::factory()->create(['user_id' => createAdminUser()->id, 'name' => 'S']);

    $id = $this->actingAs($owner)->postJson('/chores', ['name' => 'Trash', 'rotates_weekly' => true, 'rotation_member_ids' => [$b->id, $a->id]])->assertCreated()->json('id');
    $chore = Chore::find($id);
    expect($chore->rotationMembers->pluck('id')->all())->toBe([$b->id, $a->id])
        ->and($chore->last_rotated_on->toDateString())->toBe($owner->localNow()->toDateString());

    $this->actingAs($owner)->putJson("/chores/$id", ['name' => 'Trash', 'rotation_member_ids' => [$a->id, $stranger->id]])->assertUnprocessable();

    // pausing then resuming restarts the week rather than rotating immediately
    $this->actingAs($owner)->putJson("/chores/$id", ['name' => 'Trash', 'rotation_paused' => true])->assertOk();
    $chore->forceFill(['last_rotated_on' => '2026-01-05'])->save();
    $this->actingAs($owner)->putJson("/chores/$id", ['name' => 'Trash', 'rotation_paused' => false])->assertOk();
    expect($chore->fresh()->last_rotated_on->toDateString())->toBe($owner->localNow()->toDateString());
});

test('the preview shows exactly what the next rotations will do, and nothing for a paused chore', function () {
    $owner = createAdminUser();
    [$chore, [$ann, $ben, $cy], $mon, $tue] = rotatingChore($owner);
    FamilyMember::query()->update(['nickname' => null]);
    $service = app(ChoreRotationService::class);
    $today = Carbon::parse('2026-11-30 09:00:00', 'UTC'); // a Monday; the previous one was missed, so it rotates "this week"

    $weeks = $service->preview($chore->fresh(), $today, 3);
    expect($weeks)->toHaveCount(3)
        ->and($weeks[0]['week_of'])->toBe('2026-11-30')
        ->and($weeks[0]['days'])->toBe([['day' => 1, 'names' => ['Ben']], ['day' => 2, 'names' => ['Cy']]])
        ->and($weeks[1]['days'])->toBe([['day' => 1, 'names' => ['Cy']], ['day' => 2, 'names' => ['Ann']]]);

    // Do it for real and the preview was right; the next preview now starts a week later.
    $service->rotateDue($today);
    expect($mon->fresh()->family_member_id)->toBe($ben->id)->and($tue->fresh()->family_member_id)->toBe($cy->id);
    $after = $service->preview($chore->fresh(), $today, 1);
    expect($after[0]['week_of'])->toBe('2026-12-07')->and($after[0]['days'][0]['names'])->toBe(['Cy']);

    $chore->forceFill(['rotation_paused' => true])->save();
    expect($service->preview($chore->fresh(), $today))->toBe([]);

    // Over the API: family-scoped and visible to anyone who can see chores.
    $chore->forceFill(['rotation_paused' => false])->save();
    $this->actingAs($owner)->getJson("/chores/{$chore->id}/rotation")->assertOk()->assertJsonCount(4, 'weeks');
    $this->actingAs(createAdminUser())->getJson("/chores/{$chore->id}/rotation")->assertStatus(403);
});
