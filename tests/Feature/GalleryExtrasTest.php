<?php

use App\Models\Event;
use App\Models\GalleryShare;
use App\Models\GalleryTag;
use App\Models\MediaItem;
use App\Models\Recipe;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('local'));

function put3(User $user, array $over = [], string $bytes = 'binary-data'): int
{
    $meta = array_merge(['name' => 'p.jpg', 'mime' => 'image/jpeg', 'size' => strlen($bytes), 'has_thumb' => true], $over);
    $init = test()->actingAs($user)->postJson('/gallery/uploads', $meta)->assertCreated()->json();
    test()->actingAs($user)->call('PUT', $init['original']['url'], [], [], [], [], $bytes)->assertOk();
    test()->actingAs($user)->call('PUT', $init['thumb']['url'], [], [], [], [], 'thumb')->assertOk();
    test()->actingAs($user)->postJson("/gallery/uploads/{$init['id']}/complete")->assertOk();

    return $init['id'];
}

test('tag filters can match any or all of several tags', function () {
    $user = createAdminUser();
    $a = put3($user);
    $b = put3($user);
    $c = put3($user);
    $this->actingAs($user)->patchJson("/gallery/items/$a", ['tags' => ['Beach', 'Sam']])->assertNoContent();
    $this->actingAs($user)->patchJson("/gallery/items/$b", ['tags' => ['Beach']])->assertNoContent();
    $this->actingAs($user)->patchJson("/gallery/items/$c", ['tags' => ['Sam']])->assertNoContent();
    $beach = GalleryTag::where('name', 'Beach')->value('id');
    $sam = GalleryTag::where('name', 'Sam')->value('id');

    $ids = fn (array $q) => collect($this->actingAs($user)->getJson('/gallery/items?sort=added_asc&'.http_build_query($q))->json('items'))->pluck('id')->all();
    expect($ids(['tags' => "$beach,$sam", 'tag_mode' => 'all']))->toBe([$a])
        ->and($ids(['tags' => "$beach,$sam", 'tag_mode' => 'any']))->toBe([$a, $b, $c])
        ->and($ids(['tags' => (string) $beach]))->toBe([$a, $b]);
});

test('tags can be renamed, merged and deleted, only within the family', function () {
    $user = createAdminUser();
    $a = put3($user);
    $b = put3($user);
    $this->actingAs($user)->patchJson("/gallery/items/$a", ['tags' => ['birthdya']])->assertNoContent();
    $this->actingAs($user)->patchJson("/gallery/items/$b", ['tags' => ['Birthday']])->assertNoContent();
    $typo = GalleryTag::where('name', 'birthdya')->first();
    $good = GalleryTag::where('name', 'Birthday')->first();

    $this->actingAs($user)->patchJson("/gallery/tags/{$typo->id}", ['name' => 'birthday'])->assertOk()->assertJson(['merged_into' => $good->id]);
    expect(GalleryTag::count())->toBe(1)->and(MediaItem::find($a)->tags->pluck('name')->all())->toBe(['Birthday']);

    $this->actingAs($user)->patchJson("/gallery/tags/{$good->id}", ['name' => 'Party'])->assertOk()->assertJson(['merged_into' => null]);

    $other = createAdminUser();
    $this->actingAs($other)->patchJson("/gallery/tags/{$good->id}", ['name' => 'x'])->assertNotFound();
    $this->actingAs($other)->deleteJson("/gallery/tags/{$good->id}")->assertNotFound();
    $this->actingAs($user)->deleteJson("/gallery/tags/{$good->id}")->assertNoContent();
    expect(MediaItem::find($a)->tags)->toHaveCount(0);
});

test('a share link shows the album to anyone with the link, until it expires or is revoked', function () {
    $user = createAdminUser();
    $album = $user->galleryAlbums()->create(['name' => 'Trip']);
    $in = put3($user, ['album_id' => $album->id, 'name' => 'in.jpg', 'latitude' => 12.5, 'longitude' => 45.5]);
    $out = put3($user, ['name' => 'private.jpg']);

    $res = $this->actingAs($user)->postJson('/gallery/shares', ['album_id' => $album->id, 'expires_days' => 7])->assertCreated();
    $url = $res->json('url');
    $shareId = $res->json('id');
    expect(GalleryShare::find($shareId)->token_hash)->not->toContain(basename($url)); // only the hash is stored

    auth()->logout();
    $page = $this->get($url)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $page->assertInertia(fn ($p) => $p->component('gallery/Shared')->has('items', 1)->where('items.0.id', $in)->missing('items.0.latitude')->where('share.name', 'Trip'));

    // the shared page's signed file urls work without logging in; other files stay private
    $thumb = $this->get($url)->viewData('page')['props']['items'][0]['thumb_url'];
    $this->get($thumb)->assertOk();
    $privateUrl = app(\App\Services\GalleryStorage::class)->url(MediaItem::find($out), 'thumb', false, $shareId);
    $this->get($privateUrl)->assertNotFound();

    $this->get('/s/'.str_repeat('a', 40))->assertNotFound();

    $this->travel(8)->days();
    $this->get($url)->assertNotFound();
    $this->travelBack();

    $this->actingAs($user)->deleteJson("/gallery/shares/$shareId")->assertNoContent();
    auth()->logout();
    $this->get($url)->assertNotFound();
});

test('shares of hand-picked items respect the download setting and family scope', function () {
    $user = createAdminUser();
    $a = put3($user, ['name' => 'a.jpg']);
    $b = put3($user, ['name' => 'b.jpg']);
    $other = createAdminUser();
    $theirs = put3($other);

    $res = $this->actingAs($user)->postJson('/gallery/shares', ['ids' => [$a, $b, $theirs], 'allow_download' => false])->assertCreated();
    auth()->logout();
    $this->get($res->json('url'))->assertInertia(fn ($p) => $p->has('items', 2)->where('share.allow_download', false)->where('items.0.download_url', null));
    $this->get($res->json('url').'/zip')->assertForbidden();

    $this->actingAs($user)->postJson('/gallery/shares', [])->assertStatus(422);
    $this->actingAs($other)->postJson('/gallery/shares', ['album_id' => $user->galleryAlbums()->create(['name' => 'x'])->id])->assertUnprocessable();
});

test('albums, selections and shared pages download as zip files', function () {
    $user = createAdminUser();
    $album = $user->galleryAlbums()->create(['name' => 'Zip Me']);
    $a = put3($user, ['name' => 'same.jpg', 'album_id' => $album->id], 'AAAA');
    $b = put3($user, ['name' => 'same.jpg', 'album_id' => $album->id], 'BBBB');

    $zip = $this->actingAs($user)->get('/gallery/download?album='.$album->id)->assertOk()->assertHeader('Content-Type', 'application/zip');
    $body = $zip->streamedContent();
    expect(substr($body, 0, 2))->toBe('PK')->and($body)->toContain('same.jpg')->toContain('same (2).jpg');

    $this->actingAs($user)->get('/gallery/download?ids[]='.$a)->assertOk();
    $this->actingAs($user)->get('/gallery/download')->assertStatus(422);

    $res = $this->actingAs($user)->postJson('/gallery/shares', ['album_id' => $album->id])->json();
    auth()->logout();
    expect(substr($this->get($res['url'].'/zip')->assertOk()->streamedContent(), 0, 2))->toBe('PK');

    $other = createAdminUser();
    $this->actingAs($other)->get('/gallery/download?ids[]='.$a)->assertNotFound();
});

test('the same file is not uploaded twice', function () {
    $user = createAdminUser();
    $fp = hash('sha256', 'my photo');
    put3($user, ['fingerprint' => $fp]);

    $this->actingAs($user)->postJson('/gallery/uploads', ['name' => 'again.jpg', 'mime' => 'image/jpeg', 'size' => 5, 'fingerprint' => $fp])
        ->assertStatus(409)->assertJsonPath('duplicate.name', 'p.jpg');
    expect(MediaItem::count())->toBe(1);

    $other = createAdminUser(); // another family may hold the same file
    $this->actingAs($other)->postJson('/gallery/uploads', ['name' => 'again.jpg', 'mime' => 'image/jpeg', 'size' => 5, 'fingerprint' => $fp])->assertCreated();
});

test('family members can comment and react, and only remove what is theirs', function () {
    $parent = createAdminUser();
    $kid = User::factory()->create();
    $kid->assignRole('child');
    \App\Models\FamilyMember::factory()->create(['user_id' => $parent->id, 'name' => 'Kid', 'linked_user_id' => $kid->id]);
    $id = put3($parent);

    $this->actingAs($kid)->postJson("/gallery/items/$id/comments", ['body' => 'So fun!'])->assertCreated()->assertJsonPath('comments.0.mine', true);
    $this->actingAs($kid)->postJson("/gallery/items/$id/react", ['emoji' => '❤️'])->assertOk()->assertJsonPath('reactions.0.count', 1);
    $this->actingAs($parent)->postJson("/gallery/items/$id/react", ['emoji' => '❤️'])->assertJsonPath('reactions.0.count', 2);
    $this->actingAs($parent)->postJson("/gallery/items/$id/react", ['emoji' => '❤️'])->assertJsonPath('reactions.0.count', 1); // toggled off
    $this->actingAs($kid)->postJson("/gallery/items/$id/react", ['emoji' => '💩'])->assertUnprocessable();

    $commentId = $this->actingAs($parent)->getJson("/gallery/items/$id/engagement")->json('comments.0.id');
    $this->actingAs($parent)->postJson("/gallery/items/$id/comments", ['body' => 'Agreed'])->assertCreated();
    $parentComment = $this->actingAs($parent)->getJson("/gallery/items/$id/engagement")->json('comments.1.id');
    $this->actingAs($kid)->deleteJson("/gallery/comments/$parentComment")->assertForbidden();
    $this->actingAs($parent)->deleteJson("/gallery/comments/$commentId")->assertOk(); // parents moderate

    $this->actingAs($parent)->get('/gallery')->assertInertia(fn ($p) => $p->where('items.0.comment_count', 1)->where('items.0.reaction_count', 1));

    $stranger = createAdminUser();
    $this->actingAs($stranger)->getJson("/gallery/items/$id/engagement")->assertNotFound();
});

test('unsorted items can be filed into monthly albums', function () {
    $user = createAdminUser();
    $a = put3($user, ['taken_at' => '2026-06-10T12:00:00Z']);
    $b = put3($user, ['taken_at' => '2026-06-20T12:00:00Z']);
    $c = put3($user, ['taken_at' => '2026-07-02T12:00:00Z']);

    $this->actingAs($user)->postJson('/gallery/auto-albums')->assertOk()->assertJson(['albums_created' => 2, 'items_moved' => 3]);
    expect(MediaItem::find($a)->album_id)->toBe(MediaItem::find($b)->album_id)->and(MediaItem::find($c)->album_id)->not->toBe(MediaItem::find($a)->album_id);
    $this->actingAs($user)->postJson('/gallery/auto-albums')->assertOk()->assertJson(['items_moved' => 0]);
});

test('photos can be linked to events and recipes, but only your own', function () {
    $user = createAdminUser();
    $other = createAdminUser();
    $id = put3($user, ['latitude' => 10.0, 'longitude' => 20.0]);
    $event = Event::factory()->create(['user_id' => $user->id, 'starts_at' => now()->subDays(3), 'ends_at' => now()->subDays(3)->addHour()]);
    $recipe = Recipe::factory()->create(['user_id' => $user->id]);
    $theirs = Event::factory()->create(['user_id' => $other->id]);

    $this->actingAs($user)->patchJson("/gallery/items/$id", ['event_id' => $event->id, 'recipe_id' => $recipe->id])->assertNoContent();
    $this->actingAs($user)->patchJson("/gallery/items/$id", ['event_id' => $theirs->id])->assertUnprocessable();

    $this->actingAs($user)->getJson('/gallery/linkables')->assertOk()->assertJsonPath('events.0.id', $event->id)->assertJsonPath('recipes.0.id', $recipe->id);
    $ids = fn (array $q) => collect($this->actingAs($user)->getJson('/gallery/items?'.http_build_query($q))->json('items'))->pluck('id')->all();
    expect($ids(['event' => $event->id]))->toBe([$id])->and($ids(['recipe' => $recipe->id + 99]))->toBe([])->and($ids(['located' => 1]))->toBe([$id]);

    $event->delete(); // deleting the event keeps the photo
    expect(MediaItem::find($id)->event_id)->toBeNull();
});

test('the storage page summarises usage and the dashboard shows photos from this day in past years', function () {
    $user = createAdminUser();
    put3($user, ['name' => 'big.mp4', 'mime' => 'video/mp4'], str_repeat('x', 500));
    put3($user, ['taken_at' => now()->subYears(2)->toIso8601String()]);

    $this->actingAs($user)->get('/gallery/storage')->assertInertia(fn ($p) => $p
        ->component('gallery/Storage')->where('totalCount', 2)->where('byType.video.count', 1)->where('largest.0.name', 'big.mp4'));

    $this->actingAs($user)->get('/dashboard')->assertInertia(fn ($p) => $p->loadDeferredProps(fn ($p) => $p->has('onThisDay', 1)->where('onThisDay.0.years_ago', 2)));

    $kidless = User::factory()->create(); // no gallery permission -> no photos on the dashboard
    $kidless->assignRole('child');
    $kidless->revokePermissionTo('gallery.view');
});
