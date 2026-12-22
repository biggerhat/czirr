<?php

use App\Models\ApiToken;
use App\Models\FamilyList;
use App\Models\User;

function tokenFor(User $user, array $abilities = ['today:read', 'lists:add', 'pets:log'], ?DateTimeInterface $expires = null): string
{
    return ApiToken::issue($user, 'Test', $abilities, $expires)[1];
}

function bearer(string $token): array
{
    return ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
}

test('people create tokens for themselves; the plain text is shown once and only a hash is stored', function () {
    $user = createAdminUser();

    $res = $this->actingAs($user)->postJson('/settings/api-tokens', ['name' => 'Home Assistant', 'abilities' => ['lists:add', 'pets:log'], 'expires_in_days' => 30])->assertCreated();
    $plain = $res->json('token');

    expect($plain)->toStartWith('czt_')->and(strlen($plain))->toBe(44);
    $row = ApiToken::first();
    expect($row->token_hash)->toBe(hash('sha256', $plain))->not->toContain($plain)
        ->and($row->user_id)->toBe($user->id)
        ->and($row->abilities)->toBe(['lists:add', 'pets:log'])
        ->and($row->expires_at->isFuture())->toBeTrue();

    $this->actingAs($user)->get('/settings/integrations')->assertOk()->assertInertia(fn ($p) => $p
        ->component('settings/Integrations')->has('tokens', 1)->missing('tokens.0.token')->missing('tokens.0.token_hash'));
});

test('token creation is validated and capped', function () {
    $user = createAdminUser();
    $this->actingAs($user)->postJson('/settings/api-tokens', ['name' => 'x', 'abilities' => ['everything']])->assertStatus(422);
    $this->postJson('/settings/api-tokens', ['name' => 'x', 'abilities' => []])->assertStatus(422);
    $this->postJson('/settings/api-tokens', ['name' => 'x', 'abilities' => ['lists:add'], 'expires_in_days' => 5])->assertStatus(422);

    foreach (range(1, ApiToken::MAX_PER_USER) as $i) {
        ApiToken::issue($user, "t{$i}", ['today:read'], null);
    }
    $this->postJson('/settings/api-tokens', ['name' => 'one too many', 'abilities' => ['today:read']])->assertStatus(422);
});

test('you can only delete your own tokens', function () {
    $a = createAdminUser();
    $b = createAdminUser();
    [$token] = ApiToken::issue($a, 'A', ['today:read'], null);

    $this->actingAs($b)->deleteJson("/settings/api-tokens/{$token->id}")->assertNotFound();
    expect(ApiToken::count())->toBe(1);

    $this->actingAs($a)->deleteJson("/settings/api-tokens/{$token->id}")->assertNoContent();
    expect(ApiToken::count())->toBe(0);
});

test('the API refuses missing, wrong, expired and under-privileged tokens', function () {
    $user = createAdminUser();

    $this->getJson('/api/v1/today')->assertUnauthorized();
    $this->getJson('/api/v1/today', bearer('czt_'.str_repeat('a', 40)))->assertUnauthorized();
    $this->getJson('/api/v1/today', bearer('not-a-token'))->assertUnauthorized();
    $this->getJson('/api/v1/today', bearer(tokenFor($user, ['today:read'], now()->subDay())))->assertUnauthorized();

    // Valid token, wrong ability.
    $this->postJson('/api/v1/lists/items', ['list' => 'x', 'item' => 'y'], bearer(tokenFor($user, ['today:read'])))->assertForbidden();

    // A logged-in browser session is not enough: the API wants a token.
    $this->actingAs($user)->getJson('/api/v1/today')->assertUnauthorized();
});

test('today returns the digest as the token owner and records last use', function () {
    $user = createAdminUser();
    $token = tokenFor($user, ['today:read']);

    $this->getJson('/api/v1/today', bearer($token))->assertOk()->assertJsonStructure(['date', 'chores', 'meals', 'events', 'bills', 'birthdays']);
    expect(ApiToken::first()->last_used_at)->not->toBeNull();
});

test('adding a list item finds the list by name or id and appends it', function () {
    $user = createAdminUser();
    $list = FamilyList::factory()->create(['user_id' => $user->id, 'name' => 'Groceries']);
    $token = tokenFor($user);

    $this->postJson('/api/v1/lists/items', ['list' => 'groceries', 'item' => ' Milk ', 'quantity' => '2'], bearer($token))
        ->assertCreated()->assertJsonPath('list', 'Groceries')->assertJsonPath('item.name', 'Milk');
    $this->postJson('/api/v1/lists/items', ['list' => (string) $list->id, 'item' => 'Eggs'], bearer($token))->assertCreated();

    expect($list->items()->orderBy('position')->pluck('name')->all())->toBe(['Milk', 'Eggs'])
        ->and($list->items()->first()->quantity)->toBe('2');

    $this->postJson('/api/v1/lists/items', ['list' => 'Nope', 'item' => 'x'], bearer($token))->assertNotFound();
    $this->postJson('/api/v1/lists/items', ['list' => 'Groceries'], bearer($token))->assertStatus(422);

    FamilyList::factory()->create(['user_id' => $user->id, 'name' => 'Groceries']);
    $this->postJson('/api/v1/lists/items', ['list' => 'Groceries', 'item' => 'Bread'], bearer($token))->assertStatus(422)->assertJsonStructure(['ids']);
});

test('a token cannot reach another family’s lists or pets, and keeps the owner’s own permissions', function () {
    $mine = createAdminUser();
    $other = createAdminUser();
    FamilyList::factory()->create(['user_id' => $other->id, 'name' => 'Secret list']);
    $other->pets()->create(['name' => 'Rex', 'species' => 'dog']);
    $token = tokenFor($mine);

    $this->postJson('/api/v1/lists/items', ['list' => 'Secret list', 'item' => 'x'], bearer($token))->assertNotFound();
    $this->postJson('/api/v1/pets/logs', ['pet' => 'Rex', 'kind' => 'fed'], bearer($token))->assertNotFound();

    // A child can log pets (pets.create); a look-only role can't log or edit lists.
    $child = createUserWithRole('child');
    $childToken = tokenFor($child);
    $owner = $child->familyOwner();
    $owner->pets()->create(['name' => 'Biscuit', 'species' => 'dog']);
    $this->postJson('/api/v1/pets/logs', ['pet' => 'Biscuit', 'kind' => 'fed'], bearer($childToken))->assertCreated();

    // A role that can only look: the token inherits that.
    Spatie\Permission\Models\Role::create(['name' => 'lookonly'])->givePermissionTo('pets.view');
    $viewer = createUserWithRole('lookonly');
    $viewerToken = tokenFor($viewer);
    $viewer->familyOwner()->pets()->create(['name' => 'Whiskers', 'species' => 'dog']);
    $this->postJson('/api/v1/pets/logs', ['pet' => 'Whiskers', 'kind' => 'fed'], bearer($viewerToken))->assertForbidden();
    $this->postJson('/api/v1/lists/items', ['list' => 'x', 'item' => 'y'], bearer($viewerToken))->assertForbidden();
});

test('logging a pet accepts friendly words and records who did it', function () {
    $user = createAdminUser();
    $pet = $user->pets()->create(['name' => 'Biscuit', 'species' => 'dog']);
    $token = tokenFor($user);

    $this->postJson('/api/v1/pets/logs', ['pet' => 'BISCUIT', 'kind' => 'walked', 'minutes' => 20], bearer($token))
        ->assertCreated()->assertJsonPath('kind', 'walk')->assertJsonPath('pet', 'Biscuit');

    $log = $pet->logs()->first();
    expect($log->kind)->toBe('walk')->and($log->minutes)->toBe(20)->and($log->logged_by)->toBe($user->id)->and($log->user_id)->toBe($user->id);

    $this->postJson('/api/v1/pets/logs', ['pet' => 'Biscuit', 'kind' => 'juggled'], bearer($token))->assertStatus(422);
});

test('the API is throttled per token', function () {
    $user = createAdminUser();
    $token = tokenFor($user, ['today:read']);

    foreach (range(1, 60) as $i) {
        $this->getJson('/api/v1/today', bearer($token))->assertOk();
    }
    $this->getJson('/api/v1/today', bearer($token))->assertStatus(429);
    // Another token (another device) has its own allowance.
    $this->getJson('/api/v1/today', bearer(tokenFor($user, ['today:read'])))->assertOk();
});

test('the notify webhook alerts the whole family, needs a parent token, and validates', function () {
    Illuminate\Support\Facades\Notification::fake();
    $parent = createAdminUser();

    $this->postJson('/api/v1/notify', ['title' => 'Garage door open', 'body' => '10 minutes'], bearer(tokenFor($parent, ['notify:send'])))
        ->assertStatus(202)->assertJson(['sent_to' => 1]);
    Illuminate\Support\Facades\Notification::assertSentTo($parent, App\Notifications\PushAlert::class, fn ($n) => $n->title === 'Garage door open');

    $this->postJson('/api/v1/notify', ['body' => 'no title'], bearer(tokenFor($parent, ['notify:send'])))->assertStatus(422);
    $this->postJson('/api/v1/notify', ['title' => 'x'], bearer(tokenFor($parent, ['today:read'])))->assertForbidden();
});
