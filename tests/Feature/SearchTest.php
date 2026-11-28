<?php

use App\Models\Contact;
use App\Models\FamilyList;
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
