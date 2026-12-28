<?php

use App\Models\Contact;
use App\Models\FamilyList;
use App\Models\FamilyMember;
use App\Models\Recipe;

test('search finds things across the app and respects permissions and family scope', function () {
    $user = createAdminUser();
    $other = createAdminUser();

    $r = Recipe::factory()->create(['user_id' => $user->id, 'name' => 'Lemon Pasta']);
    Recipe::factory()->create(['user_id' => $other->id, 'name' => 'Lemon Secret']);
    Contact::factory()->create(['user_id' => $user->id, 'first_name' => 'Jo', 'last_name' => 'Lemonson']);

    $res = $this->actingAs($user)->getJson('/search?q=lemon')->assertOk()->json('sections');
    $byKey = collect($res)->keyBy('key');
    expect($byKey['recipes']['items'])->toHaveCount(1)
        ->and($byKey['recipes']['items'][0]['title'])->toBe('Lemon Pasta')
        ->and($byKey['recipes']['items'][0]['href'])->toBe("/recipes/{$r->id}")
        ->and($byKey['contacts']['items'][0]['title'])->toBe('Jo Lemonson');

    $this->actingAs($user)->getJson('/search?q=jo lem')->assertOk()->assertJsonPath('sections.0.key', 'contacts');
    $this->actingAs($user)->getJson('/search?q=a')->assertOk()->assertExactJson(['sections' => []]);
});

test('lists follow visibility and guests are turned away', function () {
    $user = createAdminUser();
    FamilyList::factory()->create(['user_id' => $user->id, 'name' => 'Camping gear']);
    $this->actingAs($user)->getJson('/search?q=camping')->assertOk()->assertJsonPath('sections.0.items.0.title', 'Camping gear');

    auth()->logout();
    $this->getJson('/search?q=camping')->assertUnauthorized();
});

test('search also finds pets, places, memories and family members, scoped to the family', function () {
    $user = createAdminUser();
    $other = createAdminUser();
    $o = $user->familyOwner();

    $pet = $o->pets()->create(['name' => 'Biscuit Jr', 'species' => 'dog', 'breed' => 'Beagle']);
    $place = $o->places()->create(['name' => 'Biscuit Creek Park', 'category' => 'park', 'status' => 'want', 'address' => '1 Creek Rd']);
    $o->memories()->create(['kind' => 'quote', 'body' => 'Biscuit is a good boy', 'happened_on' => '2026-06-01']);
    $o->memories()->create(['kind' => 'memory', 'body' => 'Unrelated', 'happened_on' => '2026-06-01']);
    FamilyMember::factory()->create(['user_id' => $user->id, 'name' => 'Biscuit Baker', 'nickname' => null]);
    $other->familyOwner()->places()->create(['name' => 'Biscuit Secret Spot', 'category' => 'park', 'status' => 'want']);
    $other->familyOwner()->pets()->create(['name' => 'Biscuit Elsewhere', 'species' => 'cat']);

    $byKey = collect($this->actingAs($user)->getJson('/search?q=biscuit')->assertOk()->json('sections'))->keyBy('key');

    expect($byKey['pets']['items'])->toHaveCount(1)->and($byKey['pets']['items'][0]['href'])->toBe("/pets/{$pet->id}")
        ->and($byKey['places']['items'])->toHaveCount(1)->and($byKey['places']['items'][0]['href'])->toBe("/places/{$place->id}")
        ->and($byKey['memories']['items'][0]['title'])->toBe('1 matching entry')
        ->and($byKey['memories']['items'][0]['href'])->toBe('/memories?q=biscuit')
        ->and($byKey['family']['items'][0]['title'])->toBe('Biscuit Baker');
});

test('search sections follow the viewer\'s permissions', function () {
    $child = createUserWithRole('child');
    $child->familyOwner()->places()->create(['name' => 'Zebra Zoo', 'category' => 'other', 'status' => 'want']);
    $child->familyOwner()->pets()->create(['name' => 'Zebra Pet', 'species' => 'dog']);

    $keys = collect($this->actingAs($child)->getJson('/search?q=zebra')->json('sections'))->pluck('key');

    // Kids don't hold places.view by default, so only the pet turns up.
    expect($keys)->not->toContain('places')->toContain('pets');

    // Grant the permission and the section appears.
    $child->roles->each(fn ($r) => $r->givePermissionTo('places.view'));
    app(Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $keys = collect($this->actingAs($child->fresh())->getJson('/search?q=zebra')->json('sections'))->pluck('key');
    expect($keys)->toContain('places')->toContain('pets');
});
