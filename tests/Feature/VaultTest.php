<?php

use App\Models\FamilyMember;
use App\Models\User;
use App\Models\VaultItem;
use App\Models\VaultKey;
use App\Services\VaultService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    // Cheap Argon2id so the suite stays fast; the real cost is config('vault').
    config(['vault.ops' => SODIUM_CRYPTO_PWHASH_OPSLIMIT_INTERACTIVE, 'vault.mem' => SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE]);
});

function startedVault(?User $owner = null): User
{
    $owner ??= createAdminUser();
    test()->actingAs($owner)->postJson('/vault/setup', ['pin' => '482913'])->assertCreated();

    return $owner;
}

function secondParent(User $owner): User
{
    $p = User::factory()->create();
    $p->assignRole('parent');
    FamilyMember::factory()->create(['user_id' => $owner->id, 'linked_user_id' => $p->id]);

    return $p;
}

test('the first parent starts the vault with a PIN; the page then needs unlocking', function () {
    $owner = createAdminUser();
    $this->actingAs($owner)->get('/vault')->assertInertia(fn ($p) => $p->where('state', 'none'));
    $this->postJson('/vault/setup', ['pin' => '123'])->assertStatus(422); // too short
    $this->postJson('/vault/setup', ['pin' => '482913'])->assertCreated();
    $this->postJson('/vault/setup', ['pin' => '999999'])->assertStatus(409); // one vault per family

    $this->get('/vault')->assertInertia(fn ($p) => $p->where('state', 'unlocked')); // setting up leaves it open
    $this->postJson('/vault/lock')->assertNoContent();
    $this->get('/vault')->assertInertia(fn ($p) => $p->where('state', 'locked')->where('items', []));
});

test('items are readable only while unlocked, and sealed in the database', function () {
    $owner = startedVault();
    $this->postJson('/vault/items', ['title' => 'Netflix', 'username' => 'mom@example.com', 'password' => 'hunter2-Zebra', 'url' => 'https://netflix.com', 'notes' => 'Shared profile'])->assertCreated()->assertJson(['title' => 'Netflix', 'password' => 'hunter2-Zebra', 'username' => 'mom@example.com']); // the page adds it to the list straight away

    $raw = DB::table('vault_items')->first()->payload;
    foreach (['Netflix', 'mom@example.com', 'hunter2-Zebra', 'netflix.com'] as $needle) {
        expect($raw)->not->toContain($needle);
    }
    $this->get('/vault')->assertInertia(fn ($p) => $p->where('items.0.title', 'Netflix')->where('items.0.password', 'hunter2-Zebra'));

    $this->postJson('/vault/lock');
    $this->get('/vault')->assertInertia(fn ($p) => $p->where('items', []));
    $this->postJson('/vault/items', ['title' => 'x'])->assertStatus(423);
    $this->putJson('/vault/items/'.VaultItem::first()->id, ['title' => 'x'])->assertStatus(423);
    $this->deleteJson('/vault/items/'.VaultItem::first()->id)->assertStatus(423);
});

test('only the right PIN unlocks, and too many wrong ones lock you out for a while', function () {
    $owner = startedVault();
    $this->postJson('/vault/lock');
    RateLimiter::clear("vault-pin:{$owner->id}");

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/vault/unlock', ['pin' => '000000'])->assertStatus(422);
    }
    $this->postJson('/vault/unlock', ['pin' => '482913'])->assertStatus(429); // even the right one, while locked out
    RateLimiter::clear("vault-pin:{$owner->id}");
    $this->postJson('/vault/unlock', ['pin' => '482913'])->assertOk();
    $this->get('/vault')->assertInertia(fn ($p) => $p->where('state', 'unlocked'));
});

test('the vault locks itself after the idle time', function () {
    startedVault();
    $this->get('/vault')->assertInertia(fn ($p) => $p->where('state', 'unlocked'));
    $this->travel(16)->minutes();
    $this->get('/vault')->assertInertia(fn ($p) => $p->where('state', 'locked'));
});

test('the vault key is useless without the PIN: nothing stored opens an item', function () {
    $owner = startedVault();
    $this->postJson('/vault/items', ['title' => 'Bank', 'password' => 'correct-horse']);

    $row = VaultKey::first();
    expect(VaultService::open($row, '000000'))->toBeNull();
    $key = VaultService::open($row, '482913');
    expect($key)->not->toBeNull()->and(VaultService::openItem($key, VaultItem::first())['password'])->toBe('correct-horse');
    // Neither the wrapped key nor the app key alone is the vault key.
    expect($row->wrapped)->not->toContain(base64_encode($key));
});

test('items can be edited and deleted, and another family never sees them', function () {
    $owner = startedVault();
    $id = $this->postJson('/vault/items', ['title' => 'Spotify', 'password' => 'one'])->json('id');
    $this->putJson("/vault/items/{$id}", ['title' => 'Spotify Family', 'password' => 'two'])->assertOk();
    $this->get('/vault')->assertInertia(fn ($p) => $p->where('items.0.title', 'Spotify Family')->where('items.0.password', 'two'));

    $this->postJson('/vault/items', ['title' => 'Bad', 'url' => 'javascript:alert(1)'])->assertStatus(422);
    $this->postJson('/vault/items', ['title' => ''])->assertStatus(422);

    $other = startedVault(createAdminUser());
    $this->actingAs($other)->putJson("/vault/items/{$id}", ['title' => 'hax'])->assertForbidden();
    $this->deleteJson("/vault/items/{$id}")->assertForbidden();
    $this->get('/vault')->assertInertia(fn ($p) => $p->where('items', []));

    $this->actingAs($owner)->postJson('/vault/unlock', ['pin' => '482913'])->assertOk();
    $this->deleteJson("/vault/items/{$id}")->assertNoContent();
    expect(VaultItem::count())->toBe(0);
});

test('another parent gets their own PIN from an unlocked parent, and can be removed again', function () {
    $owner = startedVault();
    $second = secondParent($owner);
    $this->postJson('/vault/items', ['title' => 'Hulu', 'password' => 'pw'])->assertCreated();

    $this->actingAs($second)->get('/vault')->assertInertia(fn ($p) => $p->where('state', 'nokey'));
    $this->actingAs($owner)->postJson('/vault/access', ['user_id' => $second->id, 'pin' => 'abc12345'])->assertOk();

    $this->actingAs($second)->postJson('/vault/unlock', ['pin' => '482913'])->assertStatus(422); // not the owner's PIN
    $this->postJson('/vault/unlock', ['pin' => 'abc12345'])->assertOk();
    $this->get('/vault')->assertInertia(fn ($p) => $p->where('items.0.title', 'Hulu')->where('people.1.has_access', true));

    // A forgotten PIN is reset by another unlocked parent.
    $this->actingAs($owner)->postJson('/vault/access', ['user_id' => $second->id, 'pin' => 'newpin99'])->assertOk();
    $this->actingAs($second)->postJson('/vault/unlock', ['pin' => 'abc12345'])->assertStatus(422);
    $this->postJson('/vault/unlock', ['pin' => 'newpin99'])->assertOk();

    // Removing access; the last holder can't be removed and you can't remove yourself.
    $this->actingAs($owner)->deleteJson("/vault/access/{$owner->id}")->assertStatus(422);
    $this->deleteJson("/vault/access/{$second->id}")->assertNoContent();
    expect(VaultKey::where('member_user_id', $second->id)->exists())->toBeFalse();
    $this->actingAs($second)->postJson('/vault/unlock', ['pin' => 'newpin99'])->assertStatus(422);
    $this->actingAs($owner)->deleteJson("/vault/access/{$owner->id}")->assertStatus(422);
});

test('access can only be given to people in this family with document access, never to kids or strangers', function () {
    $owner = startedVault();
    $stranger = createAdminUser();
    $kid = User::factory()->create();
    $kid->assignRole('child');
    FamilyMember::factory()->create(['user_id' => $owner->id, 'linked_user_id' => $kid->id]);

    $this->actingAs($owner)->postJson('/vault/access', ['user_id' => $stranger->id, 'pin' => 'abc12345'])->assertStatus(422);
    $this->postJson('/vault/access', ['user_id' => $kid->id, 'pin' => 'abc12345'])->assertStatus(422);
    $this->actingAs($kid)->get('/vault')->assertForbidden();
    $this->postJson('/vault/unlock', ['pin' => 'abc12345'])->assertForbidden();
});

test('with a PIN, opening a document file needs the vault unlocked, not the account password', function () {
    $owner = startedVault();
    $id = $this->postJson('/documents', ['title' => 'Passport', 'category' => 'identity', 'file' => UploadedFile::fake()->createWithContent('p.pdf', '%PDF secret')], ['Accept' => 'application/json'])->json('id');

    $this->postJson('/vault/lock');
    $this->withSession(['auth.password_confirmed_at' => time()])->get("/documents/{$id}/file")->assertRedirect(route('vault.index')); // the password alone isn't enough
    // The gate remembers where you were going and the unlock hands it back.
    $this->withSession(['vault_next' => url("/documents/{$id}/file")])->postJson('/vault/unlock', ['pin' => '482913'])->assertOk()->assertJson(['next' => url("/documents/{$id}/file")]);
    $this->get("/documents/{$id}/file")->assertOk();
});

test('without a PIN the document file still asks for the account password', function () {
    $owner = createAdminUser();
    $id = $this->actingAs($owner)->postJson('/documents', ['title' => 'Passport', 'category' => 'identity', 'file' => UploadedFile::fake()->createWithContent('p.pdf', '%PDF x')])->json('id');
    $this->get("/documents/{$id}/file")->assertRedirect(route('password.confirm'));
});

test('the vault keeps a trail of unlocks, wrong PINs and changes, without ever recording a password', function () {
    $owner = startedVault();
    $second = secondParent($owner);
    $this->postJson('/vault/lock');
    $this->postJson('/vault/unlock', ['pin' => 'nope-nope'])->assertStatus(422);
    $this->postJson('/vault/unlock', ['pin' => '482913'])->assertOk();
    $id = $this->postJson('/vault/items', ['title' => 'Netflix', 'password' => 'hunter2-Zebra'])->json('id');
    $this->putJson("/vault/items/{$id}", ['title' => 'Netflix 4K', 'password' => 'hunter3-Zebra']);
    $this->postJson('/vault/access', ['user_id' => $second->id, 'pin' => 'abc12345']);
    $this->deleteJson("/vault/access/{$second->id}");
    $this->deleteJson("/vault/items/{$id}")->assertNoContent();

    $log = $this->getJson('/documents/activity')->assertOk()->json();
    expect(collect($log)->pluck('action')->reverse()->values()->all())->toBe([
        'vault_created', 'vault_failed', 'vault_unlocked', 'vault_added', 'vault_edited', 'vault_access', 'vault_removed', 'vault_deleted',
    ]);
    expect(collect($log)->firstWhere('action', 'vault_deleted')['title'])->toBe('Netflix 4K');
    expect(json_encode($log))->not->toContain('hunter')->and(json_encode($log))->not->toContain('482913');
});
