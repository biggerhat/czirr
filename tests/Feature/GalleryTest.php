<?php

use App\Models\MediaItem;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('local'));

/** Runs the whole three-step upload the way the browser does. */
function uploadMedia(User $user, array $over = [], string $bytes = 'binary-data', bool $withThumb = true): int
{
    $meta = array_merge([
        'name' => 'beach.jpg', 'mime' => 'image/jpeg', 'size' => strlen($bytes),
        'width' => 800, 'height' => 600, 'taken_at' => '2026-06-01T12:00:00Z', 'has_thumb' => $withThumb,
    ], $over);

    $init = test()->actingAs($user)->postJson('/gallery/uploads', $meta)->assertCreated()->json();
    test()->actingAs($user)->call('PUT', $init['original']['url'], [], [], [], [], $bytes)->assertOk();
    if ($init['thumb']) {
        test()->actingAs($user)->call('PUT', $init['thumb']['url'], [], [], [], [], 'thumb-bytes')->assertOk();
    }
    test()->actingAs($user)->postJson("/gallery/uploads/{$init['id']}/complete")->assertOk();

    return $init['id'];
}

function kidUser(User $parent): User
{
    $kid = User::factory()->create();
    $kid->assignRole('child');
    \App\Models\FamilyMember::factory()->create(['user_id' => $parent->id, 'name' => 'Kid', 'linked_user_id' => $kid->id]);

    return $kid;
}

test('a file uploads in three steps and shows up in the gallery with signed urls', function () {
    $user = createAdminUser();
    $id = uploadMedia($user);

    $item = MediaItem::find($id);
    expect($item->status)->toBe('ready')->and($item->size)->toBe(11)->and($item->type)->toBe('image');
    Storage::disk('local')->assertExists([$item->path, $item->thumb_path]);

    $this->actingAs($user)->get('/gallery')->assertInertia(fn ($p) => $p
        ->component('gallery/Index')
        ->where('total', 1)
        ->where('items.0.id', $id)
        ->where('can.edit', true));

    $thumbUrl = app(\App\Services\GalleryStorage::class)->url($item, 'thumb');
    $this->actingAs($user)->get($thumbUrl)->assertOk();
    $this->actingAs($user)->get(str_replace('signature=', 'signature=x', $thumbUrl))->assertForbidden();
});

test('unfinished uploads stay hidden and cannot be completed without the file', function () {
    $user = createAdminUser();
    $init = $this->actingAs($user)->postJson('/gallery/uploads', ['name' => 'a.mp4', 'mime' => 'video/mp4', 'size' => 10])->assertCreated()->json();

    $this->actingAs($user)->postJson("/gallery/uploads/{$init['id']}/complete")->assertStatus(422);
    $this->actingAs($user)->get('/gallery')->assertInertia(fn ($p) => $p->where('total', 0));

    $this->artisan('gallery:prune-pending')->assertSuccessful();
    expect(MediaItem::count())->toBe(1); // too fresh to prune
    $this->travel(2)->days();
    $this->artisan('gallery:prune-pending');
    expect(MediaItem::count())->toBe(0);
});

test('only photo and video types under the size cap are accepted', function () {
    $user = createAdminUser();
    $this->actingAs($user)->postJson('/gallery/uploads', ['name' => 'x.exe', 'mime' => 'application/x-msdownload', 'size' => 5])->assertUnprocessable();
    $this->actingAs($user)->postJson('/gallery/uploads', ['name' => 'x.mp4', 'mime' => 'video/mp4', 'size' => config('gallery.max_bytes') + 1])->assertUnprocessable();
});

test('the grid filters by album, type, tag, person, favourites, dates and text, and sorts', function () {
    $user = createAdminUser();
    $member = \App\Models\FamilyMember::where('linked_user_id', $user->id)->first();
    $album = $user->galleryAlbums()->create(['name' => 'Summer']);

    $a = uploadMedia($user, ['name' => 'beach.jpg', 'taken_at' => '2026-06-01T10:00:00Z', 'album_id' => $album->id]);
    $b = uploadMedia($user, ['name' => 'party.mp4', 'mime' => 'video/mp4', 'taken_at' => '2026-07-04T10:00:00Z']);
    $c = uploadMedia($user, ['name' => 'dog.png', 'mime' => 'image/png', 'taken_at' => '2026-08-09T10:00:00Z']);

    $this->actingAs($user)->patchJson("/gallery/items/$c", ['caption' => 'Good boy', 'is_favorite' => true, 'tags' => ['Pets'], 'member_ids' => [$member->id]])->assertNoContent();
    $tagId = \App\Models\GalleryTag::first()->id;

    $ids = fn (array $q) => collect($this->actingAs($user)->getJson('/gallery/items?'.http_build_query($q))->json('items'))->pluck('id')->all();

    expect($ids([]))->toBe([$c, $b, $a])                       // newest first
        ->and($ids(['sort' => 'taken_asc']))->toBe([$a, $b, $c])
        ->and($ids(['sort' => 'name_asc']))->toBe([$a, $c, $b])
        ->and($ids(['album' => $album->id]))->toBe([$a])
        ->and($ids(['album' => 'none']))->toBe([$c, $b])
        ->and($ids(['type' => 'video']))->toBe([$b])
        ->and($ids(['favorites' => 1]))->toBe([$c])
        ->and($ids(['tags' => (string) $tagId]))->toBe([$c])
        ->and($ids(['person' => $member->id]))->toBe([$c])
        ->and($ids(['from' => '2026-07-01', 'to' => '2026-07-31']))->toBe([$b])
        ->and($ids(['q' => 'good']))->toBe([$c])
        ->and($ids(['q' => 'beach']))->toBe([$a]);
});

test('bulk actions move, favourite, tag and delete items (and their files)', function () {
    $user = createAdminUser();
    $album = $user->galleryAlbums()->create(['name' => 'Trip']);
    $a = uploadMedia($user);
    $b = uploadMedia($user);

    $this->actingAs($user)->postJson('/gallery/bulk', ['ids' => [$b, $a], 'action' => 'move', 'album_id' => $album->id])->assertOk();
    expect(MediaItem::find($a)->album_id)->toBe($album->id)
        ->and(MediaItem::find($b)->sort_order)->toBeLessThan(MediaItem::find($a)->sort_order); // keeps selection order

    $this->actingAs($user)->postJson('/gallery/bulk', ['ids' => [$a, $b], 'action' => 'tag_add', 'tags' => ['Fun', 'fun ']])->assertOk();
    expect(MediaItem::find($a)->tags)->toHaveCount(1);
    $this->actingAs($user)->postJson('/gallery/bulk', ['ids' => [$a], 'action' => 'tag_remove', 'tags' => ['FUN']])->assertOk();
    expect(MediaItem::find($a)->tags)->toHaveCount(0)->and(MediaItem::find($b)->tags)->toHaveCount(1);

    $this->actingAs($user)->postJson('/gallery/bulk', ['ids' => [$a], 'action' => 'favorite', 'value' => true])->assertOk();
    expect(MediaItem::find($a)->is_favorite)->toBeTrue();

    $path = MediaItem::find($a)->path;
    $this->actingAs($user)->postJson('/gallery/bulk', ['ids' => [$a], 'action' => 'delete'])->assertOk();
    expect(MediaItem::find($a))->toBeNull();
    Storage::disk('local')->assertMissing($path);

    $this->actingAs($user)->postJson('/gallery/bulk', ['ids' => [$b], 'action' => 'move', 'album_id' => null])->assertOk();
    $album->delete(); // photos survive an album being deleted
    expect(MediaItem::find($b))->not->toBeNull();
});

test('manual order within an album can be saved', function () {
    $user = createAdminUser();
    $album = $user->galleryAlbums()->create(['name' => 'Order']);
    $ids = [uploadMedia($user, ['album_id' => $album->id]), uploadMedia($user, ['album_id' => $album->id]), uploadMedia($user, ['album_id' => $album->id])];

    $this->actingAs($user)->postJson('/gallery/reorder', ['album_id' => $album->id, 'ids' => array_reverse($ids)])->assertNoContent();

    $order = collect($this->actingAs($user)->getJson('/gallery/items?album='.$album->id.'&sort=manual')->json('items'))->pluck('id')->all();
    expect($order)->toBe(array_reverse($ids));
});

test('kids can browse and upload but not reorganise or delete', function () {
    $parent = createAdminUser();
    $kid = kidUser($parent);
    $id = uploadMedia($kid);

    $this->actingAs($kid)->get('/gallery')->assertInertia(fn ($p) => $p->where('can.upload', true)->where('can.edit', false)->where('can.delete', false));
    $this->actingAs($kid)->postJson('/gallery/bulk', ['ids' => [$id], 'action' => 'favorite'])->assertForbidden();
    $this->actingAs($kid)->deleteJson("/gallery/items/$id")->assertForbidden();
    $this->actingAs($parent)->deleteJson("/gallery/items/$id")->assertNoContent();
});

test('another family cannot see, change or fetch your media', function () {
    $mine = createAdminUser();
    $theirs = createAdminUser();
    $id = uploadMedia($mine);
    $item = MediaItem::find($id);

    $this->actingAs($theirs)->get('/gallery')->assertInertia(fn ($p) => $p->where('total', 0));
    $this->actingAs($theirs)->patchJson("/gallery/items/$id", ['caption' => 'x'])->assertNotFound();
    $this->actingAs($theirs)->deleteJson("/gallery/items/$id")->assertNotFound();
    $this->actingAs($theirs)->postJson('/gallery/bulk', ['ids' => [$id], 'action' => 'delete'])->assertOk()->assertJson(['count' => 0]);
    expect(MediaItem::find($id))->not->toBeNull();

    $url = app(\App\Services\GalleryStorage::class)->url($item);
    $this->actingAs($theirs)->get($url)->assertNotFound();

    $theirAlbum = $theirs->galleryAlbums()->create(['name' => 'Theirs']);
    $this->actingAs($mine)->postJson('/gallery/bulk', ['ids' => [$id], 'action' => 'move', 'album_id' => $theirAlbum->id])->assertUnprocessable();
});

test('album names and covers are managed and deleting the account clears the files', function () {
    $user = createAdminUser();
    $album = $this->actingAs($user)->postJson('/gallery/albums', ['name' => 'Holiday'])->assertCreated()->json('id');
    $id = uploadMedia($user, ['album_id' => $album]);

    $this->actingAs($user)->patchJson("/gallery/albums/$album", ['name' => 'Holiday 2026', 'cover_item_id' => $id])->assertNoContent();
    $this->actingAs($user)->get('/gallery')->assertInertia(fn ($p) => $p->where('albums.0.name', 'Holiday 2026')->where('albums.0.count', 1)->whereNot('albums.0.cover_url', null));

    $path = MediaItem::find($id)->path;
    app(\App\Services\GalleryStorage::class)->purge($user->id);
    Storage::disk('local')->assertMissing($path);
});

test('pets can be marked as in a photo, filtered on, bulk-added, and stay inside the family', function () {
    $owner = createAdminUser();
    $other = createAdminUser();
    $biscuit = $owner->pets()->create(['name' => 'Biscuit', 'species' => 'dog']);
    $stranger = $other->pets()->create(['name' => 'Rex', 'species' => 'dog']);
    $a = uploadMedia($owner);
    $b = uploadMedia($owner, ['name' => 'two.jpg'], 'other-bytes');

    $this->actingAs($owner)->patchJson("/gallery/items/{$a}", ['pet_ids' => [$biscuit->id]])->assertNoContent();
    $this->actingAs($owner)->patchJson("/gallery/items/{$a}", ['pet_ids' => [$stranger->id]])->assertUnprocessable();

    $this->actingAs($owner)->get('/gallery')->assertInertia(fn ($p) => $p
        ->where('pets.0.name', 'Biscuit')->has('pets', 1)
        ->where('items', fn ($items) => collect($items)->firstWhere('id', $a)['pet_ids'][0] === $biscuit->id));

    $this->actingAs($owner)->get("/gallery?pet={$biscuit->id}")->assertInertia(fn ($p) => $p->has('items', 1)->where('items.0.id', $a));

    $this->actingAs($owner)->postJson('/gallery/bulk', ['action' => 'people_add', 'ids' => [$b], 'pet_ids' => [$biscuit->id]])->assertOk();
    expect(MediaItem::find($b)->pets()->count())->toBe(1);
    $this->actingAs($owner)->postJson('/gallery/bulk', ['action' => 'people_remove', 'ids' => [$b], 'pet_ids' => [$biscuit->id]])->assertOk();
    expect(MediaItem::find($b)->pets()->count())->toBe(0);

    // deleting the pet just detaches it
    $biscuit->delete();
    expect(MediaItem::find($a)->pets()->count())->toBe(0);
});

test('people without pet access neither see pets in the gallery nor change the tags', function () {
    $owner = createAdminUser();
    $pet = $owner->pets()->create(['name' => 'Biscuit', 'species' => 'cat']);
    $id = uploadMedia($owner);
    MediaItem::find($id)->pets()->attach($pet->id);

    $viewer = User::factory()->create();
    \App\Models\FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Viewer', 'linked_user_id' => $viewer->id]);
    $viewer->givePermissionTo(['gallery.view', 'gallery.edit']); // no role, so no pets.view
    app()->make(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($viewer->fresh())->get('/gallery')->assertInertia(fn ($p) => $p->has('pets', 0)
        ->where('items.0.pet_ids', []));
    $this->actingAs($viewer->fresh())->patchJson("/gallery/items/{$id}", ['pet_ids' => []])->assertNoContent();
    expect(MediaItem::find($id)->pets()->count())->toBe(1);
});
