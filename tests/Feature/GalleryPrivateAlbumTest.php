<?php

use App\Models\FamilyMember;
use App\Models\GalleryShare;
use App\Models\MediaItem;
use App\Models\User;

require_once __DIR__.'/GalleryExtrasTest.php';

beforeEach(fn () => Storage::fake('local'));

/** Owner + a member who is allowed in + a member who isn't. */
function privateFamily(): array
{
    $owner = createAdminUser();
    $allowed = User::factory()->create();
    $allowed->assignRole('parent');
    $blocked = User::factory()->create();
    $blocked->assignRole('parent');
    $allowedMember = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Allowed', 'linked_user_id' => $allowed->id]);
    FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Blocked', 'linked_user_id' => $blocked->id]);

    $album = $owner->galleryAlbums()->create(['name' => 'Surprise party']);
    $secret = put3($owner, ['name' => 'secret.jpg', 'album_id' => $album->id], 'SECRET');
    $open = put3($owner, ['name' => 'open.jpg'], 'OPEN');

    test()->actingAs($owner)->patchJson("/gallery/albums/{$album->id}", ['restricted' => true, 'member_ids' => [$allowedMember->id]])->assertNoContent();

    return compact('owner', 'allowed', 'blocked', 'album', 'secret', 'open');
}

test('a private album and its photos are invisible to people who are not on the list', function () {
    ['owner' => $owner, 'allowed' => $allowed, 'blocked' => $blocked, 'album' => $album, 'secret' => $secret, 'open' => $open] = privateFamily();

    $ids = fn (User $u, string $q = '') => collect(test()->actingAs($u)->getJson("/gallery/items?sort=added_asc$q")->json('items'))->pluck('id')->all();
    expect($ids($owner))->toBe([$secret, $open])
        ->and($ids($allowed))->toBe([$secret, $open])
        ->and($ids($blocked))->toBe([$open])
        ->and($ids($blocked, '&album='.$album->id))->toBe([]);

    // Direct access by id is a plain 404.
    $this->actingAs($blocked)->patchJson("/gallery/items/$secret", ['caption' => 'hi'])->assertNotFound();
    $this->actingAs($blocked)->deleteJson("/gallery/items/$secret")->assertNotFound();
    $this->actingAs($blocked)->getJson("/gallery/items/$secret/engagement")->assertNotFound();
    $this->actingAs($blocked)->patchJson("/gallery/albums/{$album->id}", ['name' => 'Hacked'])->assertNotFound();
    expect(MediaItem::withoutGlobalScopes()->whereKey($secret)->exists())->toBeTrue();
});

test('other features do not leak private photos either', function () {
    ['owner' => $owner, 'blocked' => $blocked, 'album' => $album, 'secret' => $secret, 'open' => $open] = privateFamily();
    $this->actingAs($owner)->patchJson("/gallery/items/$secret", ['caption' => 'balloons', 'tags' => ['party']])->assertNoContent();

    // search, downloads, backups, shares, year in review
    $this->actingAs($blocked)->getJson('/search?q=balloons')->assertJson(['sections' => []]);
    $this->actingAs($owner)->getJson('/search?q=balloons')->assertJsonPath('sections.0.key', 'gallery');
    $this->actingAs($blocked)->getJson('/gallery/download?album='.$album->id)->assertStatus(422);
    $this->actingAs($blocked)->getJson('/gallery/download?ids[]='.$secret)->assertNotFound();
    $backup = $this->actingAs($owner)->get('/gallery/download?backup=1')->streamedContent();
    expect($backup)->toContain('Surprise party/secret.jpg');
    $kidBackup = $this->actingAs($blocked)->get('/gallery/download?backup=1');
    expect($kidBackup->getStatusCode())->toBe(200);
    expect($kidBackup->streamedContent())->not->toContain('secret.jpg');
    $this->actingAs($blocked)->postJson('/gallery/shares', ['ids' => [$secret]])->assertUnprocessable();
    $this->actingAs($blocked)->postJson('/gallery/shares', ['album_id' => $album->id])->assertUnprocessable();

    // can't smuggle photos in or out via album ids
    $this->actingAs($blocked)->postJson('/gallery/bulk', ['ids' => [$open], 'action' => 'move', 'album_id' => $album->id])->assertUnprocessable();
    $this->actingAs($blocked)->postJson('/gallery/uploads', ['name' => 'x.jpg', 'mime' => 'image/jpeg', 'size' => 5, 'album_id' => $album->id])->assertUnprocessable();
    $this->actingAs($blocked)->postJson('/gallery/bulk', ['ids' => [$secret], 'action' => 'delete'])->assertOk();
    expect(MediaItem::withoutGlobalScopes()->whereKey($secret)->exists())->toBeTrue();
});

test('making an album private kills its public links; only the owner or creator can change who sees it', function () {
    $owner = createAdminUser();
    $other = User::factory()->create();
    $other->assignRole('parent');
    FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Other', 'linked_user_id' => $other->id]);
    $album = $owner->galleryAlbums()->create(['name' => 'Trip']);
    put3($owner, ['album_id' => $album->id]);

    $share = $this->actingAs($owner)->postJson('/gallery/shares', ['album_id' => $album->id])->assertCreated()->json();
    expect(GalleryShare::count())->toBe(1);

    // a parent who isn't the creator can edit the album's name but not its privacy
    $this->actingAs($other)->patchJson("/gallery/albums/{$album->id}", ['name' => 'Beach trip'])->assertNoContent();
    $this->actingAs($other)->patchJson("/gallery/albums/{$album->id}", ['restricted' => true])->assertForbidden();

    $this->actingAs($owner)->patchJson("/gallery/albums/{$album->id}", ['restricted' => true, 'member_ids' => []])->assertNoContent();
    expect(GalleryShare::count())->toBe(0);
    auth()->logout();
    $this->get($share['url'])->assertNotFound();

    // the creator keeps access even though nobody is on the list; the owner always does
    $mineId = $this->actingAs($other)->postJson('/gallery/albums', ['name' => 'Mine', 'restricted' => true, 'member_ids' => []])->assertCreated()->json('id');
});

test('the gallery page shows no private album chip or inflated counts to outsiders', function () {
    ['allowed' => $allowed, 'blocked' => $blocked] = privateFamily();

    $this->actingAs($blocked)->get('/gallery')->assertInertia(fn ($p) => $p->has('albums', 0)->where('counts.total', 1));
});

test('listed members see the private album marked as private', function () {
    ['allowed' => $allowed] = privateFamily();

    $this->actingAs($allowed)->get('/gallery')->assertInertia(fn ($p) => $p->has('albums', 1)->where('albums.0.restricted', true)->where('counts.total', 2));
});

test('the creator and the owner still see a private album nobody is listed on', function () {
    $owner = createAdminUser();
    $other = User::factory()->create();
    $other->assignRole('parent');
    FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Other', 'linked_user_id' => $other->id]);
    $mineId = $this->actingAs($other)->postJson('/gallery/albums', ['name' => 'Mine', 'restricted' => true, 'member_ids' => []])->assertCreated()->json('id');

    $this->actingAs($other)->get('/gallery')->assertInertia(fn ($p) => $p->where('albums', fn ($a) => collect($a)->pluck('id')->contains($mineId)));
    $this->actingAs($owner)->get('/gallery')->assertInertia(fn ($p) => $p->where('albums', fn ($a) => collect($a)->pluck('id')->contains($mineId)));
});
