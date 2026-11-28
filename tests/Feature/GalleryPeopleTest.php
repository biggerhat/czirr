<?php

use App\Models\GalleryPerson;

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
