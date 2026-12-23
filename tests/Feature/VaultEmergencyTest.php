<?php

use App\Models\FamilyMember;
use App\Models\User;
use App\Models\VaultEmergency;
use App\Notifications\PushAlert;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    config(['vault.ops' => SODIUM_CRYPTO_PWHASH_OPSLIMIT_INTERACTIVE, 'vault.mem' => SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE]);
});

function emergencyFamily(): array
{
    $owner = createAdminUser();
    test()->actingAs($owner)->postJson('/vault/setup', ['pin' => '482913'])->assertCreated();
    test()->postJson('/vault/items', ['title' => 'Netflix', 'password' => 'hunter22'])->assertCreated();
    $trusted = User::factory()->create();
    $trusted->assignRole('parent');
    FamilyMember::factory()->create(['user_id' => $owner->id, 'linked_user_id' => $trusted->id]);

    return [$owner, $trusted];
}

test('the full emergency path: code, request, wait, own PIN — and every step tells the family', function () {
    Notification::fake();
    [$owner, $trusted] = emergencyFamily();

    $res = $this->actingAs($owner)->postJson('/vault/emergency', ['grantee_user_id' => $trusted->id, 'wait_days' => 3])->assertCreated();
    $code = $res->json('code');
    expect($code)->toMatch('/^([A-Z2-9]{4}-){5}[A-Z2-9]{4}$/');
    // Only a wrapped key is stored: nothing readable about the code or the vault key.
    expect(json_encode(VaultEmergency::first()->getAttributes()))->not->toContain($code);

    $this->app['auth']->forgetGuards();
    $this->actingAs($trusted)->get('/vault')->assertInertia(fn ($p) => $p->where('state', 'nokey')->where('emergency.is_grantee', true)->where('emergency.request', null));

    // A wrong code is refused; the right one (any case, dashes optional) starts the clock.
    $this->postJson('/vault/emergency/request', ['code' => 'AAAA-AAAA-AAAA-AAAA-AAAA-AAAA'])->assertStatus(422);
    $this->postJson('/vault/emergency/request', ['code' => strtolower(str_replace('-', '', $code))])->assertOk();
    Notification::assertSentTo($owner, PushAlert::class, fn ($n) => str_contains($n->title, 'requested'));

    // Too early to open.
    $this->postJson('/vault/emergency/open', ['code' => $code, 'pin' => '777777'])->assertStatus(422);

    $this->travel(4)->days();
    $this->postJson('/vault/emergency/open', ['code' => $code, 'pin' => '777777'])->assertOk();
    expect(VaultEmergency::count())->toBe(0); // the code is spent

    $this->postJson('/vault/unlock', ['pin' => '777777'])->assertOk();
    $this->get('/vault')->assertInertia(fn ($p) => $p->where('state', 'unlocked')->where('items.0.title', 'Netflix')->where('items.0.password', 'hunter22'));
});

test('a parent with access can cancel a request, and then it cannot be opened', function () {
    Notification::fake();
    [$owner, $trusted] = emergencyFamily();
    $code = $this->actingAs($owner)->postJson('/vault/emergency', ['grantee_user_id' => $trusted->id, 'wait_days' => 1])->json('code');

    $this->actingAs($trusted)->postJson('/vault/emergency/request', ['code' => $code])->assertOk();
    // The one asking has no vault key, so they can't cancel their own request.
    $this->postJson('/vault/emergency/cancel')->assertForbidden();

    $this->actingAs($owner)->get('/vault')->assertInertia(fn ($p) => $p->where('emergency.request.ready', false));
    $this->postJson('/vault/emergency/cancel')->assertNoContent();

    $this->travel(2)->days();
    $this->actingAs($trusted)->postJson('/vault/emergency/open', ['code' => $code, 'pin' => '777777'])->assertStatus(422);
});

test('only the named person can use it, wrong codes are rate limited, and the page is parents only', function () {
    [$owner, $trusted] = emergencyFamily();
    $other = User::factory()->create();
    $other->assignRole('parent');
    FamilyMember::factory()->create(['user_id' => $owner->id, 'linked_user_id' => $other->id]);
    $code = $this->actingAs($owner)->postJson('/vault/emergency', ['grantee_user_id' => $trusted->id, 'wait_days' => 3])->json('code');

    $this->actingAs($other)->postJson('/vault/emergency/request', ['code' => $code])->assertForbidden();

    RateLimiter::clear('vault-emergency:'.$trusted->id);
    $this->actingAs($trusted);
    foreach (range(1, 5) as $_) {
        $this->postJson('/vault/emergency/request', ['code' => 'WRONG-CODE'])->assertStatus(422);
    }
    $this->postJson('/vault/emergency/request', ['code' => $code])->assertStatus(429);

    $kid = createUserWithRole('child');
    $this->actingAs($kid)->postJson('/vault/emergency/request', ['code' => $code])->assertForbidden();
});

test('setting it up needs an unlocked vault, a real other parent, and a sensible wait', function () {
    [$owner, $trusted] = emergencyFamily();
    $this->actingAs($owner)->postJson('/vault/emergency', ['grantee_user_id' => $owner->id, 'wait_days' => 3])->assertStatus(422);
    $this->postJson('/vault/emergency', ['grantee_user_id' => $trusted->id, 'wait_days' => 99])->assertStatus(422);
    $this->postJson('/vault/emergency', ['grantee_user_id' => User::factory()->create()->id, 'wait_days' => 3])->assertStatus(422);

    $this->postJson('/vault/lock')->assertNoContent();
    $this->postJson('/vault/emergency', ['grantee_user_id' => $trusted->id, 'wait_days' => 3])->assertStatus(423);
    expect(VaultEmergency::count())->toBe(0);
});

test('turning it off removes the slot and the old code stops working', function () {
    [$owner, $trusted] = emergencyFamily();
    $code = $this->actingAs($owner)->postJson('/vault/emergency', ['grantee_user_id' => $trusted->id, 'wait_days' => 1])->json('code');
    $this->deleteJson('/vault/emergency')->assertNoContent();
    $this->actingAs($trusted)->postJson('/vault/emergency/request', ['code' => $code])->assertForbidden();
});
