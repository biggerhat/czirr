<?php

use App\Models\FamilyMember;
use App\Models\User;
use App\Support\FamilyMenu;

test('a family admin hides pages for the whole family', function () {
    $owner = createAdminUser();
    $this->actingAs($owner)->putJson('/family-menu', ['hidden' => ['/gatherings', '/school', '/gatherings']])->assertOk()
        ->assertJson(['hidden' => ['/gatherings', '/school']]);
    expect($owner->fresh()->hidden_nav)->toBe(['/gatherings', '/school']);

    // Everyone in the family gets the list, not just the person who set it.
    $member = User::factory()->create();
    $member->assignRole('parent');
    FamilyMember::factory()->create(['user_id' => $owner->id, 'linked_user_id' => $member->id]);
    $this->actingAs($member)->get('/dashboard')->assertInertia(fn ($p) => $p->where('hiddenNav', ['/gatherings', '/school']));

    // Another family is unaffected.
    $other = createAdminUser();
    $this->actingAs($other)->get('/dashboard')->assertInertia(fn ($p) => $p->where('hiddenNav', []));
});

test('hiding can be undone, and unknown or essential pages are refused', function () {
    $owner = createAdminUser();
    $this->actingAs($owner)->putJson('/family-menu', ['hidden' => []])->assertOk()->assertJson(['hidden' => []]);
    foreach (['/dashboard', '/calendar', '/family', '/nonsense', '/admin/health'] as $bad) {
        $this->actingAs($owner)->putJson('/family-menu', ['hidden' => [$bad]])->assertUnprocessable();
    }
    $this->actingAs($owner)->putJson('/family-menu', [])->assertUnprocessable();
});

test('only people who can edit the family may change the menu', function () {
    $owner = createAdminUser();
    $kid = User::factory()->create();
    $kid->assignRole('child');
    FamilyMember::factory()->create(['user_id' => $owner->id, 'linked_user_id' => $kid->id]);
    $this->actingAs($kid)->putJson('/family-menu', ['hidden' => ['/pets']])->assertForbidden();
    expect($owner->fresh()->hidden_nav)->toBeNull();
});

test('every hideable page in the menu catalogue is accepted by the server, and nothing else is', function () {
    $keep = ['/dashboard', '/calendar', '/family', '/chores', '/games', '/admin/health'];
    $hrefs = collect([base_path('resources/js/lib/navItems.ts'), base_path('resources/js/lib/sections.ts')])
        ->flatMap(function ($file) {
            preg_match_all("/href:\s*'(\/[^']*)'/", file_get_contents($file), $m);

            return $m[1];
        })->unique()->reject(fn ($h) => in_array($h, $keep, true))->sort()->values()->all();

    $server = collect(FamilyMenu::HIDEABLE)->sort()->values()->all();
    expect($server)->toBe($hrefs);
});
