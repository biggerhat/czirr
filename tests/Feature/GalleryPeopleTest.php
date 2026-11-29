<?php

use App\Models\FamilyMember;
use App\Models\GalleryPerson;
use App\Models\User;
use App\Notifications\PushAlert;
use Illuminate\Support\Facades\Notification;

require_once __DIR__.'/GalleryExtrasTest.php';

beforeEach(fn () => Storage::fake('local'));

test('non-family people can be created once, tagged, filtered and found by search', function () {
    $user = createAdminUser();
    $a = put3($user);
    $b = put3($user);

    $id = $this->actingAs($user)->postJson('/gallery/people', ['name' => 'Grandma Sue'])->assertCreated()->json('id');
    // same name in any case returns the same person
    expect($this->actingAs($user)->postJson('/gallery/people', ['name' => ' grandma sue '])->json('id'))->toBe($id);

    $this->actingAs($user)->patchJson("/gallery/items/$a", ['person_ids' => [$id]])->assertNoContent();

    $ids = fn (string $q) => collect($this->actingAs($user)->getJson("/gallery/items?sort=added_asc&$q")->json('items'))->pluck('id')->all();
    expect($ids("guest=$id"))->toBe([$a])
        ->and($ids('q=sue'))->toBe([$a])
        ->and(collect($this->actingAs($user)->getJson("/gallery/items?guest=$id")->json('items.0.person_ids'))->all())->toBe([$id]);

    $this->actingAs($user)->post('/gallery/bulk', ['ids' => [$b], 'action' => 'people_add', 'person_ids' => [$id]])->assertOk();
    expect($ids("guest=$id"))->toBe([$a, $b]);
    $this->actingAs($user)->post('/gallery/bulk', ['ids' => [$a, $b], 'action' => 'people_remove', 'person_ids' => [$id]])->assertOk();
    expect($ids("guest=$id"))->toBe([]);
});

test('renaming onto an existing person merges, deleting keeps the photos', function () {
    $user = createAdminUser();
    $a = put3($user);
    $b = put3($user);
    $sue = $this->actingAs($user)->postJson('/gallery/people', ['name' => 'Sue'])->json('id');
    $susan = $this->actingAs($user)->postJson('/gallery/people', ['name' => 'Susan'])->json('id');
    $this->actingAs($user)->patchJson("/gallery/items/$a", ['person_ids' => [$sue]])->assertNoContent();
    $this->actingAs($user)->patchJson("/gallery/items/$b", ['person_ids' => [$susan]])->assertNoContent();

    $this->actingAs($user)->patchJson("/gallery/people/$sue", ['name' => 'susan'])->assertOk()->assertJson(['merged_into' => $susan]);
    expect(GalleryPerson::count())->toBe(1)
        ->and(GalleryPerson::first()->items()->count())->toBe(2);

    $this->actingAs($user)->deleteJson("/gallery/people/$susan")->assertNoContent();
    expect(GalleryPerson::count())->toBe(0);
    $this->actingAs($user)->getJson('/gallery/items')->assertJsonCount(2, 'items');
});

test('people are scoped to the family', function () {
    $user = createAdminUser();
    $other = createAdminUser();
    $theirs = $this->actingAs($other)->postJson('/gallery/people', ['name' => 'Stranger'])->json('id');
    $mine = put3($user);

    $this->actingAs($user)->patchJson("/gallery/items/$mine", ['person_ids' => [$theirs]])->assertUnprocessable();
    $this->actingAs($user)->patchJson("/gallery/people/$theirs", ['name' => 'X'])->assertNotFound();
    $this->actingAs($user)->deleteJson("/gallery/people/$theirs")->assertNotFound();
});

test('the uploader is alerted about other people\'s comments but not their own', function () {
    Notification::fake();
    $parent = createAdminUser();
    $parent->updatePushSubscription('https://push.example.com/a', 'p256', 'auth');
    $kid = User::factory()->create();
    $kid->assignRole('child');
    FamilyMember::factory()->create(['user_id' => $parent->id, 'name' => 'Kid', 'linked_user_id' => $kid->id]);
    $id = put3($parent);

    $this->actingAs($parent)->postJson("/gallery/items/$id/comments", ['body' => 'mine'])->assertCreated();
    Notification::assertNothingSent();

    $this->actingAs($kid)->postJson("/gallery/items/$id/comments", ['body' => 'Love it'])->assertCreated();
    Notification::assertSentTo($parent, PushAlert::class, fn ($n) => str_contains($n->title, 'commented on your photo') && $n->body === 'Love it');
});

test('the full backup files photos by album with an index, and is for editors only', function () {
    $user = createAdminUser();
    $album = $user->galleryAlbums()->create(['name' => 'Beach Trip']);
    put3($user, ['name' => 'a.jpg', 'album_id' => $album->id], 'AAAA');
    $loose = put3($user, ['name' => '=evil.jpg'], 'BBBB');
    $this->actingAs($user)->patchJson("/gallery/items/$loose", ['caption' => '=HYPERLINK("x")', 'tags' => ['Pets']])->assertNoContent();

    $body = $this->actingAs($user)->get('/gallery/download?backup=1')->assertOk()->streamedContent();
    expect(substr($body, 0, 2))->toBe('PK')
        ->and($body)->toContain('Beach Trip/a.jpg')->toContain('Unsorted/')->toContain('index.csv')
        ->toContain("'=evil.jpg")->toContain("'=HYPERLINK")->toContain('Pets');

    $kid = User::factory()->create();
    $kid->assignRole('child');
    FamilyMember::factory()->create(['user_id' => $user->id, 'name' => 'Kid', 'linked_user_id' => $kid->id]);
    $this->actingAs($kid)->get('/gallery/download?backup=1')->assertForbidden();
});

test('the people page counts each person\'s ready items and links into the filtered gallery', function () {
    $owner = createAdminUser();
    $sam = \App\Models\FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null]);
    $sue = new \App\Models\GalleryPerson(['name' => 'Grandma Sue']);
    $sue->user_id = $owner->id;
    $sue->save();

    $mk = function (string $status) use ($owner) {
        $i = $owner->mediaItems()->create([
            'type' => 'image', 'status' => $status, 'original_name' => 'a.jpg', 'path' => 'gallery/'.uniqid().'.jpg',
            'thumb_path' => 'gallery/t'.uniqid().'.jpg', 'mime' => 'image/jpeg', 'size' => 10, 'taken_at' => now(),
        ]);

        return $i;
    };
    $a = $mk('ready');
    $b = $mk('ready');
    $pending = $mk('pending');
    foreach ([$a, $b, $pending] as $i) {
        $i->members()->attach($sam->id);
    }
    $a->people()->attach($sue->id);

    $res = $this->actingAs($owner)->get('/gallery/people');
    $res->assertOk();
    $cards = collect($res->viewData('page')['props']['people']);
    $samCard = $cards->firstWhere('name', 'Sam');
    $sueCard = $cards->firstWhere('name', 'Grandma Sue');

    expect($samCard['count'])->toBe(2)->and($samCard['href'])->toBe("/gallery?person={$sam->id}")->and($samCard['cover'])->not->toBeNull()
        ->and($sueCard['count'])->toBe(1)->and($sueCard['href'])->toBe("/gallery?guest={$sue->id}")
        ->and($cards->first()['name'])->toBe('Sam'); // most photos first
});

test('the people page is for the family only', function () {
    $owner = createAdminUser();
    $other = createAdminUser();
    \App\Models\FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null]);

    $names = collect($this->actingAs($other)->get('/gallery/people')->viewData('page')['props']['people'])->pluck('name');
    expect($names)->not->toContain('Sam');
    auth()->logout();
    $this->get('/gallery/people')->assertRedirect('/login');
});
