<?php

use App\Models\FamilyMember;
use App\Models\SchoolPoint;
use App\Models\User;
use App\Services\ChoreScoreService;
use App\Services\HeadsUp;
use App\Services\RewardService;

function pointsFamily(): array
{
    $owner = createAdminUser();
    $member = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null]);
    $kid = User::factory()->create();
    $kid->assignRole('child');
    $member->update(['linked_user_id' => $kid->id]);

    return [$owner, $member, $kid];
}

test('a child ticks homework and it waits for a parent; approving gives the points', function () {
    [$owner, $member, $kid] = pointsFamily();
    $item = $owner->schoolItems()->create(['family_member_id' => $member->id, 'kind' => 'assignment', 'title' => 'Fractions', 'due_on' => now()->addDay()->toDateString()]);

    $this->actingAs($kid)->postJson("/school/items/{$item->id}/toggle")->assertOk()->assertJson(['done' => true]);
    expect(SchoolPoint::count())->toBe(0);
    $this->actingAs($kid)->get('/school')->assertInertia(fn ($p) => $p->where('items.0.waiting', true)->where('items.0.worth', 5)->where('approvals', 0));

    // Kids cannot approve their own work.
    $this->actingAs($kid)->postJson("/school/items/{$item->id}/approve")->assertForbidden();

    $this->actingAs($owner)->get('/school')->assertInertia(fn ($p) => $p->where('approvals', 1));
    $this->actingAs($owner)->postJson("/school/items/{$item->id}/approve")->assertOk()->assertJson(['points' => 5]);
    $this->actingAs($owner)->postJson("/school/items/{$item->id}/approve")->assertOk(); // idempotent
    expect(SchoolPoint::count())->toBe(1);
    expect(app(ChoreScoreService::class)->getOverallScores($owner->id)->firstWhere('family_member_id', $member->id)['total'])->toBe(5);
    expect(app(RewardService::class)->balances($owner->id)[$member->id])->toBe(5);
    $this->actingAs($owner)->get('/school')->assertInertia(fn ($p) => $p->where('items.0.points', 5)->where('items.0.waiting', false)->where('approvals', 0));
});

test('once approved only a parent can reopen it, and reopening takes the points back', function () {
    [$owner, $member, $kid] = pointsFamily();
    $item = $owner->schoolItems()->create(['family_member_id' => $member->id, 'kind' => 'form', 'title' => 'Slip']);
    $this->actingAs($kid)->postJson("/school/items/{$item->id}/toggle")->assertOk();
    $this->actingAs($owner)->postJson("/school/items/{$item->id}/approve")->assertOk()->assertJson(['points' => 2]);

    $this->actingAs($kid)->postJson("/school/items/{$item->id}/toggle")->assertForbidden();
    expect($item->fresh()->done_at)->not->toBeNull();

    $this->actingAs($owner)->postJson("/school/items/{$item->id}/toggle")->assertOk()->assertJson(['done' => false]);
    expect(SchoolPoint::count())->toBe(0);
});

test('a parent ticking an item is approved on the spot, and deleting the item keeps the points', function () {
    [$owner, $member] = pointsFamily();
    $item = $owner->schoolItems()->create(['family_member_id' => $member->id, 'kind' => 'assignment', 'title' => 'Essay', 'due_on' => now()->toDateString()]);

    $this->actingAs($owner)->postJson("/school/items/{$item->id}/toggle")->assertOk();
    expect(SchoolPoint::first()->points)->toBe(5);

    $this->actingAs($owner)->deleteJson("/school/items/{$item->id}")->assertNoContent();
    expect(SchoolPoint::count())->toBe(1)->and(SchoolPoint::first()->school_item_id)->toBeNull();
});

test('reading earns a point per ten minutes (capped), parent entries count at once, kids wait', function () {
    [$owner, $member, $kid] = pointsFamily();
    $today = now()->toDateString();

    $this->actingAs($kid)->postJson('/school/reading', ['family_member_id' => $member->id, 'title' => 'Matilda', 'read_on' => $today, 'minutes' => 35])->assertCreated();
    expect(SchoolPoint::count())->toBe(0);
    $log = $owner->readingLogs()->first();
    $this->actingAs($kid)->postJson("/school/reading/{$log->id}/approve")->assertForbidden();
    $this->actingAs($owner)->postJson("/school/reading/{$log->id}/approve")->assertOk()->assertJson(['points' => 3]);

    $this->actingAs($owner)->postJson('/school/reading', ['family_member_id' => $member->id, 'title' => 'Long one', 'read_on' => $today, 'minutes' => 200])->assertCreated();
    $this->actingAs($owner)->postJson('/school/reading', ['family_member_id' => $member->id, 'title' => 'Short', 'read_on' => $today, 'minutes' => 5])->assertCreated();
    expect(SchoolPoint::orderBy('id')->pluck('points')->all())->toBe([3, 5]); // 200 min is capped at 5, 5 min earns none

    $short = $owner->readingLogs()->where('title', 'Short')->first();
    $this->actingAs($owner)->postJson("/school/reading/{$short->id}/approve")->assertUnprocessable();
});

test('only recent work can be approved, and other families cannot', function () {
    [$owner, $member] = pointsFamily();
    $old = $owner->schoolItems()->create(['family_member_id' => $member->id, 'kind' => 'assignment', 'title' => 'Old', 'due_on' => now()->subMonth()->toDateString()]);
    $old->forceFill(['done_at' => now()->subDays(30)])->save();
    $recent = $owner->schoolItems()->create(['family_member_id' => $member->id, 'kind' => 'assignment', 'title' => 'New']);
    $recent->forceFill(['done_at' => now()])->save();

    $this->actingAs($owner)->postJson("/school/items/{$old->id}/approve")->assertUnprocessable();
    $this->actingAs($owner)->get('/school')->assertInertia(fn ($p) => $p->where('approvals', 1));

    $other = createAdminUser();
    $this->actingAs($other)->postJson("/school/items/{$recent->id}/approve")->assertForbidden();
    $open = $owner->schoolItems()->create(['family_member_id' => $member->id, 'kind' => 'assignment', 'title' => 'Not done']);
    $this->actingAs($owner)->postJson("/school/items/{$open->id}/approve")->assertUnprocessable();
});

test('school points count toward the week and Heads up nudges parents', function () {
    [$owner, $member, $kid] = pointsFamily();
    $item = $owner->schoolItems()->create(['family_member_id' => $member->id, 'kind' => 'assignment', 'title' => 'Maps']);
    $this->actingAs($kid)->postJson("/school/items/{$item->id}/toggle")->assertOk();

    expect(collect(app(HeadsUp::class)->for($owner))->pluck('key'))->toContain('school-approve');
    expect(collect(app(HeadsUp::class)->for($kid))->pluck('key'))->not->toContain('school-approve');

    $this->actingAs($owner)->postJson("/school/items/{$item->id}/approve")->assertOk();
    expect(collect(app(HeadsUp::class)->for($owner))->pluck('key'))->not->toContain('school-approve');

    $week = app(ChoreScoreService::class)->getWeeklyScores($owner->id)->firstWhere('family_member_id', $member->id);
    expect($week['school_points'])->toBe(5)->and($week['weekly_total'])->toBe(5);
    $board = app(ChoreScoreService::class)->getScoreboard($owner->id)['weekly']->firstWhere('family_member_id', $member->id);
    expect($board['school_points'])->toBe(5);
});

test('two approvals at once give the points once and neither fails', function () {
    [$owner, $member] = pointsFamily();
    $item = $owner->schoolItems()->create(['family_member_id' => $member->id, 'kind' => 'assignment', 'title' => 'Maps']);
    $item->forceFill(['done_at' => now()])->save();

    // Losing the race: the award already exists when the insert runs, so the unique key refuses it.
    $service = app(App\Services\SchoolPointsService::class);
    $first = $service->awardItem($item, $owner->id);
    $write = new ReflectionMethod($service, 'write');
    $second = $write->invoke($service, $owner->id, $member->id, 5, 'Maps', $owner->id, $item->id);

    expect($second->id)->toBe($first->id)->and(SchoolPoint::count())->toBe(1);
});

test('a parent can change the point values and they apply to the page and the awards', function () {
    [$owner, $member] = pointsFamily();
    $this->actingAs($owner)->putJson('/school/points', ['assignment' => 9, 'form' => 0, 'reading_minutes_per_point' => 5, 'reading_max' => 3])->assertOk();

    $item = $owner->schoolItems()->create(['family_member_id' => $member->id, 'kind' => 'assignment', 'title' => 'Maps']);
    $item->forceFill(['done_at' => now()])->save();
    $award = app(App\Services\SchoolPointsService::class)->awardItem($item->fresh(), $owner->id);
    expect($award->points)->toBe(9);

    $form = $owner->schoolItems()->create(['family_member_id' => $member->id, 'kind' => 'form', 'title' => 'Slip']);
    $form->forceFill(['done_at' => now()])->save();
    expect(app(App\Services\SchoolPointsService::class)->awardItem($form->fresh(), $owner->id))->toBeNull();
});

test('a child cannot change the point values', function () {
    [$owner] = pointsFamily();
    $kid = createUserWithRole('child');
    $this->actingAs($kid)->putJson('/school/points', ['assignment' => 50, 'form' => 50, 'reading_minutes_per_point' => 1, 'reading_max' => 20])->assertForbidden();
});
