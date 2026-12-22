<?php

use App\Models\FamilyMember;
use App\Models\HealthRecord;
use App\Models\User;
use App\Notifications\PushAlert;
use App\Services\HeadsUp;
use Carbon\Carbon;
use Illuminate\Support\Facades\Notification;

function healthKid(): array
{
    $owner = createAdminUser();
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null]);

    return [$owner, $kid];
}

function health(User $owner, FamilyMember $kid, array $a): HealthRecord
{
    $r = new HealthRecord(['family_member_id' => $kid->id, 'kind' => 'checkup', 'title' => 'Check-up', 'occurred_on' => '2026-01-01', ...$a]);
    $r->user_id = $owner->id;
    $r->save();

    return $r;
}

test('records are added per person and listed', function () {
    [$owner, $kid] = healthKid();
    $this->actingAs($owner)->postJson('/health-records', ['family_member_id' => $kid->id, 'kind' => 'vaccine', 'title' => 'Flu shot', 'occurred_on' => now()->toDateString(), 'provider' => 'Dr. Kim', 'next_due_on' => now()->addYear()->toDateString()])->assertCreated();
    $this->actingAs($owner)->postJson('/health-records', ['family_member_id' => $kid->id, 'kind' => 'bogus', 'title' => 'x', 'occurred_on' => now()->toDateString()])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/health-records', ['family_member_id' => $kid->id, 'kind' => 'checkup', 'title' => 'x', 'occurred_on' => now()->toDateString(), 'next_due_on' => now()->subDay()->toDateString()])->assertUnprocessable();

    $this->actingAs($owner)->get('/health-records')->assertInertia(fn ($p) => $p->component('health-records/Index')->has('records', 1)->has('due', 1)->where('can.create', true));
});

test('kids can read records but not add or delete; other families are shut out', function () {
    [$owner, $kid] = healthKid();
    $r = health($owner, $kid, ['title' => 'Flu shot']);

    $child = User::factory()->create();
    $child->assignRole('child');
    FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Login', 'linked_user_id' => $child->id]);
    $this->actingAs($child)->get('/health-records')->assertOk()->assertInertia(fn ($p) => $p->where('can.create', false)->has('records', 1));
    $this->actingAs($child)->postJson('/health-records', ['family_member_id' => $kid->id, 'kind' => 'checkup', 'title' => 'x', 'occurred_on' => now()->toDateString()])->assertForbidden();
    $this->actingAs($child)->deleteJson("/health-records/{$r->id}")->assertForbidden();

    $other = createAdminUser();
    $this->actingAs($other)->get('/health-records')->assertInertia(fn ($p) => $p->has('records', 0));
    $this->actingAs($other)->deleteJson("/health-records/{$r->id}")->assertForbidden();
    $this->actingAs($other)->postJson('/health-records', ['family_member_id' => $kid->id, 'kind' => 'checkup', 'title' => 'x', 'occurred_on' => now()->toDateString()])->assertUnprocessable();
    $this->actingAs($owner)->deleteJson("/health-records/{$r->id}")->assertNoContent();
});

test('a newer record with the same title retires the old due date, per person', function () {
    [$owner, $kid] = healthKid();
    $other = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Alex', 'nickname' => null]);
    health($owner, $kid, ['title' => 'Flu shot', 'occurred_on' => '2026-01-01', 'next_due_on' => '2026-11-01']);
    health($owner, $other, ['title' => 'Flu shot', 'occurred_on' => '2026-01-01', 'next_due_on' => '2026-11-01']);
    expect(HealthRecord::openDue(HealthRecord::all()))->toHaveCount(2);

    health($owner, $kid, ['title' => 'Flu shot', 'occurred_on' => '2026-11-05']); // Sam did it; Alex didn't
    $open = HealthRecord::openDue(HealthRecord::all());
    expect($open)->toHaveCount(1)->and($open->first()->family_member_id)->toBe($other->id);
});

test('heads up and the 9 am reminder go to parents', function () {
    Carbon::setTestNow('2027-03-03 09:00:00');
    Notification::fake();
    [$owner, $kid] = healthKid();
    $owner->forceFill(['timezone' => 'UTC', 'email_verified_at' => now()])->save();
    health($owner, $kid, ['title' => 'Dental cleaning', 'next_due_on' => '2027-03-10']);
    health($owner, $kid, ['title' => 'Eye exam', 'next_due_on' => '2027-02-20']);
    health($owner, $kid, ['title' => 'Far', 'next_due_on' => '2027-12-01']);

    $keys = collect(app(HeadsUp::class)->for($owner))->pluck('key');
    expect($keys)->toContain('health-late')->toContain('health-soon');

    $this->artisan('health:remind')->expectsOutputToContain('Sent 1')->assertSuccessful();
    Notification::assertSentTo($owner, PushAlert::class, fn ($n) => $n->title === 'Dental cleaning is due in 7 days' && $n->body === 'Sam');
    $this->artisan('health:remind')->expectsOutputToContain('Sent 0')->assertSuccessful();
    Carbon::setTestNow();
});
