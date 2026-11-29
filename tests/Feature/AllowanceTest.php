<?php

use App\Models\Allowance;
use App\Models\Chore;
use App\Models\ChoreAssignment;
use App\Models\ChoreCompletion;
use App\Models\FamilyMember;
use App\Models\SavingsEntry;
use App\Models\SavingsGoal;
use App\Notifications\PushAlert;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => Carbon::setTestNow('2026-06-14 14:00:00')); // Sunday 9:00 in Chicago
afterEach(fn () => Carbon::setTestNow());

function allowanceKid($owner): FamilyMember
{
    $owner->forceFill(['timezone' => 'America/Chicago'])->save();

    return FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null]);
}

test('parents set an allowance; the first payment is never retroactive', function () {
    $owner = createAdminUser();
    $kid = allowanceKid($owner);

    $this->actingAs($owner)->putJson("/savings/{$kid->id}/allowance", ['weekly_amount' => 5, 'per_point' => 0.1, 'pay_day' => 0, 'is_active' => true])->assertOk();
    $a = Allowance::first();
    expect((float) $a->weekly_amount)->toBe(5.0)->and($a->last_paid_on->toDateString())->toBe('2026-06-14');

    $this->artisan('allowance:pay')->assertSuccessful();
    expect(SavingsEntry::count())->toBe(0); // set up today, so nothing is paid today
});

test('allowance is paid on pay day: base plus per-point, only approved points from the last 7 days', function () {
    Notification::fake();
    $owner = createAdminUser();
    $kid = allowanceKid($owner);
    $chore = Chore::factory()->create(['user_id' => $owner->id, 'points' => 10]);
    $asg = ChoreAssignment::factory()->create(['chore_id' => $chore->id, 'family_member_id' => $kid->id, 'day_of_week' => 1]);
    $mk = fn (string $date, string $status) => ChoreCompletion::create([
        'chore_assignment_id' => $asg->id, 'family_member_id' => $kid->id, 'completed_date' => $date, 'points_earned' => 10, 'status' => $status,
    ]);
    $mk('2026-06-08', 'approved');
    $mk('2026-06-10', 'approved');
    $mk('2026-06-12', 'pending');   // not approved: ignored
    $mk('2026-05-20', 'approved');  // too old: ignored

    $a = $owner->allowances()->create(['family_member_id' => $kid->id, 'weekly_amount' => 5, 'per_point' => 0.1, 'pay_day' => 0]);
    $a->forceFill(['last_paid_on' => '2026-06-07'])->save();

    $this->artisan('allowance:pay')->assertSuccessful();

    $entry = SavingsEntry::first();
    expect((float) $entry->amount)->toBe(7.0)->and($entry->note)->toBe('Weekly allowance ($5.00 + 20 pts)');

    $this->artisan('allowance:pay'); // once per pay day
    expect(SavingsEntry::count())->toBe(1);
});

test('wrong day, early morning or paused means no payment', function () {
    $owner = createAdminUser();
    $kid = allowanceKid($owner);
    $a = $owner->allowances()->create(['family_member_id' => $kid->id, 'weekly_amount' => 5, 'pay_day' => 3]);
    $a->forceFill(['last_paid_on' => '2026-06-01'])->save();
    $this->artisan('allowance:pay');                       // Sunday, pay day is Wednesday
    $a->forceFill(['pay_day' => 0])->save();
    Carbon::setTestNow('2026-06-14 10:00:00');             // 5:00 local
    $this->artisan('allowance:pay');
    Carbon::setTestNow('2026-06-14 14:00:00');
    $a->forceFill(['is_active' => false])->save();
    $this->artisan('allowance:pay');

    expect(SavingsEntry::count())->toBe(0);
});

test('goals track the balance, celebrate once, and re-arm after a payout', function () {
    Notification::fake();
    $owner = createAdminUser();
    $kid = allowanceKid($owner);
    $linked = createAdminUser();
    $kid->forceFill(['linked_user_id' => $linked->id])->save();

    $this->actingAs($owner)->postJson('/savings/goals', ['family_member_id' => $kid->id, 'name' => 'Bike', 'target' => 100])->assertCreated();
    $this->actingAs($owner)->postJson('/savings', ['family_member_id' => $kid->id, 'amount' => 60])->assertCreated();
    expect(SavingsGoal::first()->reached_at)->toBeNull();
    Notification::assertNothingSentTo($linked);

    $id = $this->actingAs($owner)->postJson('/savings', ['family_member_id' => $kid->id, 'amount' => 50])->assertCreated()->json('id');
    expect(SavingsGoal::first()->reached_at)->not->toBeNull();
    Notification::assertSentTo($linked, PushAlert::class, fn ($n) => str_contains($n->body, 'Bike'));

    $this->actingAs($owner)->postJson('/savings', ['family_member_id' => $kid->id, 'amount' => 5]);
    Notification::assertSentToTimes($linked, PushAlert::class, 1); // not again

    $this->actingAs($owner)->postJson('/savings', ['family_member_id' => $kid->id, 'amount' => -100]);
    expect(SavingsGoal::first()->reached_at)->toBeNull();      // spent it: goal is open again

    $account = collect($this->actingAs($owner)->get('/savings')->viewData('page')['props']['accounts'])->firstWhere('id', $kid->id);
    expect($account['goals'][0])->toMatchArray(['name' => 'Bike', 'reached' => false, 'pct' => 15]);
});

test('kids can set goals for themselves only; other families are walled off', function () {
    $kidUser = createUserWithRole('child');
    $mine = FamilyMember::where('linked_user_id', $kidUser->id)->first();
    $sibling = FamilyMember::factory()->create(['user_id' => $mine->user_id]);
    $stranger = createAdminUser();

    $this->actingAs($kidUser)->postJson('/savings/goals', ['family_member_id' => $mine->id, 'name' => 'Lego', 'target' => 40])->assertCreated();
    $this->actingAs($kidUser)->postJson('/savings/goals', ['family_member_id' => $sibling->id, 'name' => 'x', 'target' => 40])->assertForbidden();
    $this->actingAs($kidUser)->putJson("/savings/{$mine->id}/allowance", ['weekly_amount' => 99, 'per_point' => 0, 'pay_day' => 0, 'is_active' => true])->assertForbidden();

    $goal = SavingsGoal::first();
    $this->actingAs($stranger)->deleteJson("/savings/goals/{$goal->id}")->assertForbidden();
    $this->actingAs($kidUser)->deleteJson("/savings/goals/{$goal->id}")->assertNoContent();
});
