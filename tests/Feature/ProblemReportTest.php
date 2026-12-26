<?php

use App\Models\ProblemReport;
use App\Notifications\PushAlert;
use Illuminate\Support\Facades\Notification;

test('anyone in the family can report a problem, with the page but never the query string', function () {
    Notification::fake();
    $owner = createAdminUser();
    $kid = App\Models\User::factory()->create();
    $kid->assignRole('child');
    App\Models\FamilyMember::factory()->create(['user_id' => $owner->id, 'linked_user_id' => $kid->id, 'name' => 'Sam', 'nickname' => null]);

    $this->actingAs($kid)->postJson('/problem-reports', ['note' => 'It says today is Christmas', 'path' => '/dashboard?q=secret#top'])->assertCreated();

    $r = ProblemReport::first();
    expect($r->path)->toBe('/dashboard')->and($r->user_id)->toBe($owner->id)->and($r->reporter_id)->toBe($kid->id);
    Notification::assertSentTo($owner, PushAlert::class, fn (PushAlert $n) => str_contains($n->body, 'Christmas'));
});

test('a report needs a real note and a path', function () {
    $owner = createAdminUser();
    $this->actingAs($owner)->postJson('/problem-reports', ['note' => 'x', 'path' => '/a'])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/problem-reports', ['note' => 'something odd', 'path' => 'http://evil.test'])->assertUnprocessable();
    expect(ProblemReport::count())->toBe(0);
});

test('only admins read, fix and delete reports, and only their own family\'s', function () {
    $owner = createAdminUser();
    $this->actingAs($owner)->postJson('/problem-reports', ['note' => 'Broken thing', 'path' => '/lists'])->assertCreated();
    $id = ProblemReport::first()->id;

    $this->actingAs($owner)->get('/admin/health')->assertInertia(fn ($p) => $p->has('reports', 1)->where('reports.0.note', 'Broken thing')->where('reports.0.resolved', false));
    $this->actingAs($owner)->patchJson("/problem-reports/{$id}/resolve")->assertOk()->assertJson(['resolved' => true]);

    $parent = createUserWithRole('parent');
    $this->actingAs($parent)->patchJson("/problem-reports/{$id}/resolve")->assertForbidden();
    $this->actingAs($parent)->deleteJson("/problem-reports/{$id}")->assertForbidden();

    $otherAdmin = createAdminUser();
    $this->actingAs($otherAdmin)->deleteJson("/problem-reports/{$id}")->assertStatus(403);
    expect(ProblemReport::count())->toBe(1);

    $this->actingAs($owner)->deleteJson("/problem-reports/{$id}")->assertNoContent();
    expect(ProblemReport::count())->toBe(0);
});
