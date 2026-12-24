<?php

use App\Models\ChoreCompletion;
use App\Models\FamilyMember;
use App\Models\ReadingLog;
use App\Models\SchoolItem;
use App\Models\User;
use App\Services\WeeklyRecapService;
use Carbon\Carbon;

function cardWeek(): Carbon
{
    return Carbon::parse(now()->toDateTimeString())->startOfWeek(Carbon::MONDAY);
}

function samCard($response): ?array
{
    return collect($response->viewData('page')['props']['report']['members'])->firstWhere('name', 'Sam');
}

function cardSetup(): array
{
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'UTC'])->save();
    $sam = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null]);
    $chore = $owner->chores()->create(['name' => 'Dishes', 'points' => 5, 'is_active' => true]);
    $assignment = $chore->assignments()->create(['family_member_id' => $sam->id, 'day_of_week' => cardWeek()->dayOfWeekIso % 7]);

    return [$owner, $sam, $chore, $assignment];
}

test('a week shows chores, reading and school work for each person', function () {
    [$owner, $sam, , $assignment] = cardSetup();
    $monday = cardWeek();
    foreach ([0, 1] as $d) {
        ChoreCompletion::create(['chore_assignment_id' => $assignment->id, 'family_member_id' => $sam->id, 'completed_date' => $monday->copy()->addDays($d)->toDateString(), 'points_earned' => 5, 'status' => 'approved']);
    }
    $log = new ReadingLog(['family_member_id' => $sam->id, 'title' => 'Matilda', 'read_on' => $monday->toDateString(), 'minutes' => 30]);
    $log->user_id = $owner->id;
    $log->save();
    $done = new SchoolItem(['family_member_id' => $sam->id, 'kind' => 'assignment', 'title' => 'Maths sheet', 'subject' => 'Maths', 'due_on' => $monday->toDateString()]);
    $done->user_id = $owner->id;
    $done->done_at = $monday->copy()->addHours(10);
    $done->save();
    $open = new SchoolItem(['family_member_id' => $sam->id, 'kind' => 'assignment', 'title' => 'Essay', 'due_on' => $monday->copy()->addDays(2)->toDateString()]);
    $open->user_id = $owner->id;
    $open->save();

    $r = $this->actingAs($owner)->get('/report-card')->assertOk()->assertInertia(fn ($p) => $p->component('report-card/Index')->where('current', true)->where('next', null));
    $c = samCard($r);
    expect($c['chores']['done'])->toBe(2)->and($c['chores']['top'][0]['name'])->toBe('Dishes')
        ->and($c['school']['reading_minutes'])->toBe(30)->and($c['school']['finished'][0]['title'])->toBe('Maths sheet')
        ->and($c['school']['open'][0]['title'])->toBe('Essay')
        ->and($c['highlight'])->toContain('2 chores done')->toContain('30 minutes');
});

test('an earlier week is chosen with ?week, never the future, and counts only that week', function () {
    [$owner, $sam, , $assignment] = cardSetup();
    $last = cardWeek()->subWeek();
    ChoreCompletion::create(['chore_assignment_id' => $assignment->id, 'family_member_id' => $sam->id, 'completed_date' => $last->toDateString(), 'points_earned' => 5, 'status' => 'approved']);

    $r = $this->actingAs($owner)->get('/report-card?week='.$last->copy()->addDays(3)->toDateString())->assertInertia(fn ($p) => $p
        ->where('report.week_of', $last->toDateString())->where('current', false)->whereNot('next', null));
    expect(samCard($r)['chores']['done'])->toBe(1);
    expect(samCard($this->actingAs($owner)->get('/report-card'))['chores']['done'])->toBe(0);
    $this->actingAs($owner)->get('/report-card?week='.cardWeek()->addWeeks(5)->toDateString())->assertInertia(fn ($p) => $p->where('current', true));
    $this->actingAs($owner)->get('/report-card?week=garbage')->assertOk();
});

test('pending chores do not count and other families see nothing of it', function () {
    [$owner, $sam, , $assignment] = cardSetup();
    ChoreCompletion::create(['chore_assignment_id' => $assignment->id, 'family_member_id' => $sam->id, 'completed_date' => cardWeek()->toDateString(), 'points_earned' => 5, 'status' => 'pending']);

    expect(samCard($this->actingAs($owner)->get('/report-card'))['chores']['done'])->toBe(0);
    $other = createAdminUser();
    expect(samCard($this->actingAs($other)->get('/report-card')))->toBeNull();
});

test('school figures are left out for someone without school.view', function () {
    [$owner, $sam] = cardSetup();
    $log = new ReadingLog(['family_member_id' => $sam->id, 'title' => 'x', 'read_on' => cardWeek()->toDateString(), 'minutes' => 10]);
    $log->user_id = $owner->id;
    $log->save();
    $viewer = User::factory()->create();
    $viewer->givePermissionTo('chores.view');
    FamilyMember::factory()->create(['user_id' => $owner->id, 'linked_user_id' => $viewer->id]);

    $report = app(\App\Services\ReportCardService::class)->week($viewer->fresh(), cardWeek());
    $card = collect($report['members'])->firstWhere('name', 'Sam');
    expect($card['chores'])->not->toBeNull()->and($card['school'])->toBeNull();
});

test('the Sunday recap carries one line per person', function () {
    [$owner, $sam, , $assignment] = cardSetup();
    ChoreCompletion::create(['chore_assignment_id' => $assignment->id, 'family_member_id' => $sam->id, 'completed_date' => cardWeek()->toDateString(), 'points_earned' => 5, 'status' => 'approved']);

    $recap = app(WeeklyRecapService::class)->build($owner);
    expect(collect($recap['report'])->first(fn ($l) => str_contains($l, 'Sam')))->toContain('1 chore done');
});

test('a month adds up the same figures, and leaves out the streak', function () {
    [$owner, $sam, , $assignment] = cardSetup();
    $first = Carbon::parse(now()->toDateTimeString())->startOfMonth();
    foreach ([0, 2, 4] as $d) {
        ChoreCompletion::create(['chore_assignment_id' => $assignment->id, 'family_member_id' => $sam->id, 'completed_date' => $first->copy()->addDays($d)->toDateString(), 'points_earned' => 5, 'status' => 'approved']);
    }
    $log = new ReadingLog(['family_member_id' => $sam->id, 'title' => 'Matilda', 'read_on' => $first->toDateString(), 'minutes' => 45]);
    $log->user_id = $owner->id;
    $log->save();

    $r = $this->actingAs($owner)->get('/report-card?month='.$first->format('Y-m'))->assertOk();
    $card = samCard($r);
    expect($r->viewData('page')['props']['report']['kind'])->toBe('month')
        ->and($card['chores']['done'])->toBe(3)->and($card['chores']['points'])->toBe(15)->and($card['chores']['streak'])->toBeNull()
        ->and($card['school']['reading_minutes'])->toBe(45)
        ->and($r->viewData('page')['props']['next'])->toBeNull()
        ->and($r->viewData('page')['props']['canNote'])->toBeFalse();

    // Never the future, never nonsense.
    $future = $this->actingAs($owner)->get('/report-card?month='.$first->copy()->addMonths(3)->format('Y-m'))->assertOk();
    expect($future->viewData('page')['props']['current'])->toBeTrue();
    $this->actingAs($owner)->get('/report-card?month=nope')->assertOk();
});

test('school points show on the card', function () {
    [$owner, $sam] = cardSetup();
    $item = $owner->schoolItems()->create(['family_member_id' => $sam->id, 'kind' => 'assignment', 'title' => 'Maps']);
    $this->actingAs($owner)->postJson("/school/items/{$item->id}/toggle")->assertOk(); // a parent's tick is approved at once

    $card = samCard($this->actingAs($owner)->get('/report-card')->assertOk());
    expect($card['school']['points'])->toBe(5)->and($card['highlight'])->toContain('5 school points');
});

test('a parent writes a note on a week; kids read it, cannot write it, and other families cannot see it', function () {
    [$owner, $sam] = cardSetup();
    $kid = User::factory()->create();
    $kid->assignRole('child');
    $sam->update(['linked_user_id' => $kid->id]);
    $monday = cardWeek()->toDateString();

    $this->actingAs($kid)->putJson('/report-card/notes', ['family_member_id' => $sam->id, 'week_of' => $monday, 'body' => 'x'])->assertForbidden();
    $this->actingAs($owner)->putJson('/report-card/notes', ['family_member_id' => $sam->id, 'week_of' => $monday, 'body' => 'So proud of the reading!'])->assertOk();
    $this->actingAs($owner)->putJson('/report-card/notes', ['family_member_id' => $sam->id, 'week_of' => $monday, 'body' => 'Edited'])->assertOk(); // replaces
    expect(DB::table('report_card_notes')->count())->toBe(1);

    expect(samCard($this->actingAs($kid)->get('/report-card'))['note'])->toBe('Edited');
    expect(samCard($this->actingAs($owner)->get('/report-card?week='.cardWeek()->subWeek()->toDateString()))['note'])->toBeNull();

    // Another family's member is refused, the future is refused, and an empty note removes it.
    $stranger = FamilyMember::factory()->create();
    $this->actingAs($owner)->putJson('/report-card/notes', ['family_member_id' => $stranger->id, 'week_of' => $monday, 'body' => 'hi'])->assertUnprocessable();
    $this->actingAs($owner)->putJson('/report-card/notes', ['family_member_id' => $sam->id, 'week_of' => cardWeek()->addWeeks(2)->toDateString(), 'body' => 'hi'])->assertUnprocessable();
    $this->actingAs($owner)->putJson('/report-card/notes', ['family_member_id' => $sam->id, 'week_of' => $monday, 'body' => '  '])->assertOk();
    expect(DB::table('report_card_notes')->count())->toBe(0);
});
