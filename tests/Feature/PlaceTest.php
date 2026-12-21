<?php

use App\Models\Place;
use App\Models\PlacePhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Carbon::setTestNow('2026-06-15 12:00:00'));
afterEach(fn () => Carbon::setTestNow());

function place($owner, array $attrs = []): Place
{
    return $owner->familyOwner()->places()->create(['name' => 'Maple Park', 'category' => 'park', 'status' => 'want', ...$attrs]);
}

test('a place keeps its details, and a rating only counts once you have been', function () {
    $admin = createAdminUser();

    $id = $this->actingAs($admin)->postJson('/places', [
        'name' => 'Maple Park', 'category' => 'playground', 'status' => 'want', 'rating' => 5,
        'address' => '12 Maple St', 'best_for' => 'Toddlers, go before 10am', 'amenities' => ['restrooms', 'shade', 'shade'],
        'notes' => 'Zipline is the big hit.',
    ])->assertCreated()->json('id');

    $place = Place::find($id);
    expect($place->user_id)->toBe($admin->id)->and($place->author_id)->toBe($admin->id)
        ->and($place->rating)->toBeNull()
        ->and($place->amenities)->toBe(['restrooms', 'shade']);

    $this->actingAs($admin)->putJson("/places/{$id}", ['name' => 'Maple Park', 'category' => 'playground', 'status' => 'been', 'rating' => 4])->assertOk();
    expect($place->refresh()->rating)->toBe(4);
});

test('bad categories, amenities and ratings are rejected', function () {
    $admin = createAdminUser();
    $ok = ['name' => 'X', 'category' => 'park', 'status' => 'want'];

    $this->actingAs($admin)->postJson('/places', [...$ok, 'name' => ''])->assertUnprocessable();
    $this->actingAs($admin)->postJson('/places', [...$ok, 'category' => 'casino'])->assertUnprocessable();
    $this->actingAs($admin)->postJson('/places', [...$ok, 'amenities' => ['jetpack']])->assertUnprocessable();
    $this->actingAs($admin)->postJson('/places', [...$ok, 'status' => 'been', 'rating' => 9])->assertUnprocessable();
});

test('the list and detail pages show a place with its extras', function () {
    $admin = createAdminUser();
    $p = place($admin);
    $p->visits()->make(['visited_on' => '2026-06-01', 'note' => 'Sunny'])->forceFill(['user_id' => $admin->id])->save();

    $this->actingAs($admin)->get('/places')->assertInertia(fn ($page) => $page
        ->component('places/Index')->has('places', 1)->where('places.0.last_visited', '2026-06-01')->where('places.0.visit_count', 1));
    $this->actingAs($admin)->get("/places/{$p->id}")->assertInertia(fn ($page) => $page
        ->component('places/Show')->where('place.name', 'Maple Park')->has('visits', 1));
});

test('visits are logged, flip a wish to been, and need a real date', function () {
    $admin = createAdminUser();
    $p = place($admin);

    $this->actingAs($admin)->postJson("/places/{$p->id}/visits", ['visited_on' => '2030-01-01'])->assertUnprocessable();
    $this->actingAs($admin)->postJson("/places/{$p->id}/visits", ['visited_on' => '2026-06-14', 'note' => 'Loved the zipline'])->assertCreated();

    expect($p->refresh()->status)->toBe('been')->and($p->visits)->toHaveCount(1);
});

test('links must be http or https', function () {
    $admin = createAdminUser();
    $p = place($admin);

    $this->actingAs($admin)->postJson("/places/{$p->id}/links", ['label' => 'Hours', 'url' => 'javascript:alert(1)'])->assertUnprocessable();
    $this->actingAs($admin)->postJson("/places/{$p->id}/links", ['label' => 'Hours', 'url' => 'ftp://example.com'])->assertUnprocessable();
    $this->actingAs($admin)->postJson("/places/{$p->id}/links", ['label' => 'Hours', 'url' => 'https://example.com/hours'])->assertCreated();
    expect($p->links)->toHaveCount(1);
});

test('photos are private, the first becomes the cover, and deleting cleans up', function () {
    $admin = createAdminUser();
    $other = createAdminUser();
    $p = place($admin);

    $first = $this->actingAs($admin)->post("/places/{$p->id}/photos", ['photo' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertCreated()->json();
    $second = $this->actingAs($admin)->post("/places/{$p->id}/photos", ['photo' => UploadedFile::fake()->image('b.jpg')], ['Accept' => 'application/json'])->assertCreated()->json();

    expect($p->refresh()->cover_photo_id)->toBe($first['id']);
    $path = PlacePhoto::find($first['id'])->path;
    Storage::disk(config('gallery.disk'))->assertExists($path);

    $this->actingAs($admin)->get($first['url'])->assertOk();
    $this->actingAs($other)->get($first['url'])->assertForbidden();

    $this->actingAs($admin)->postJson("/places/{$p->id}/cover", ['photo_id' => $second['id']])->assertOk();
    expect($p->refresh()->cover_photo_id)->toBe($second['id']);

    // Deleting the cover falls back to the remaining photo and removes the file.
    $this->actingAs($admin)->deleteJson("/places/photos/{$second['id']}")->assertNoContent();
    expect($p->refresh()->cover_photo_id)->toBe($first['id']);

    $this->actingAs($admin)->deleteJson("/places/{$p->id}")->assertNoContent();
    Storage::disk(config('gallery.disk'))->assertMissing($path);
    expect(PlacePhoto::count())->toBe(0);
});

test('only images are accepted and a place holds a limited number', function () {
    $admin = createAdminUser();
    $p = place($admin);

    $this->actingAs($admin)->post("/places/{$p->id}/photos", ['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertUnprocessable();

    foreach (range(1, Place::MAX_PHOTOS) as $i) {
        $this->actingAs($admin)->post("/places/{$p->id}/photos", ['photo' => UploadedFile::fake()->image("{$i}.jpg")], ['Accept' => 'application/json'])->assertCreated();
    }
    $this->actingAs($admin)->post("/places/{$p->id}/photos", ['photo' => UploadedFile::fake()->image('extra.jpg')], ['Accept' => 'application/json'])->assertUnprocessable();
});

test('kids can browse and add but not edit or delete', function () {
    $child = createUserWithRole('child');
    $p = place($child);

    $this->actingAs($child)->get('/places')->assertOk()->assertInertia(fn ($page) => $page->where('can.create', true)->where('can.edit', false));
    $this->actingAs($child)->postJson('/places', ['name' => 'Creek', 'category' => 'water', 'status' => 'want'])->assertCreated();
    $this->actingAs($child)->postJson("/places/{$p->id}/visits", ['visited_on' => '2026-06-14'])->assertCreated();
    $this->actingAs($child)->putJson("/places/{$p->id}", ['name' => 'Changed', 'category' => 'park', 'status' => 'want'])->assertForbidden();
    $this->actingAs($child)->deleteJson("/places/{$p->id}")->assertForbidden();
    $visitId = $p->visits()->value('id');
    $this->actingAs($child)->deleteJson("/places/visits/{$visitId}")->assertForbidden();
});

test('another family\'s places, photos, links and visits are off limits', function () {
    $admin = createAdminUser();
    $other = createAdminUser();
    $theirs = place($other);
    $photo = $this->actingAs($other)->post("/places/{$theirs->id}/photos", ['photo' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->json();
    $link = $this->actingAs($other)->postJson("/places/{$theirs->id}/links", ['label' => 'Site', 'url' => 'https://example.com'])->json();
    $visit = $this->actingAs($other)->postJson("/places/{$theirs->id}/visits", ['visited_on' => '2026-06-01'])->json();

    $this->actingAs($admin)->get("/places/{$theirs->id}")->assertForbidden();
    $this->actingAs($admin)->putJson("/places/{$theirs->id}", ['name' => 'Mine now', 'category' => 'park', 'status' => 'want'])->assertForbidden();
    $this->actingAs($admin)->deleteJson("/places/{$theirs->id}")->assertForbidden();
    $this->actingAs($admin)->postJson("/places/{$theirs->id}/visits", ['visited_on' => '2026-06-01'])->assertForbidden();
    $this->actingAs($admin)->postJson("/places/{$theirs->id}/links", ['label' => 'x', 'url' => 'https://example.com'])->assertForbidden();
    $this->actingAs($admin)->get($photo['url'])->assertForbidden();
    $this->actingAs($admin)->deleteJson("/places/photos/{$photo['id']}")->assertForbidden();
    $this->actingAs($admin)->deleteJson("/places/links/{$link['id']}")->assertForbidden();
    $this->actingAs($admin)->deleteJson("/places/visits/{$visit['id']}")->assertForbidden();
    $this->actingAs($admin)->get('/places')->assertInertia(fn ($page) => $page->has('places', 0));
});
