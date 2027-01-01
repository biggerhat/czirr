<?php

use App\Enums\DefaultRole;

// What a child's login can open by default. Parents see everything; kids keep their day,
// lists, games, gallery and pets, and nothing that is the grown-ups' business.

test('the default child role holds only what a child needs', function () {
    $perms = DefaultRole::Child->permissions();

    foreach (['recipes', 'cookbooks', 'meal-plans', 'contacts', 'memories', 'places', 'growth'] as $module) {
        expect(collect($perms)->filter(fn ($p) => str_starts_with($p, $module.'.'))->all())->toBe([], "child must hold no {$module} permission");
    }

    expect($perms)->toContain('chores.view')->toContain('lists.view')->toContain('gallery.view')->toContain('pets.view');
});

test('kids cannot open the grown-up pages', function (string $path) {
    $kid = createUserWithRole('child');

    $this->actingAs($kid)->get($path)->assertForbidden();
})->with([
    '/recipes', '/cookbooks', '/meal-plans', '/contacts', '/memories', '/places', '/growth', '/health', '/health-records',
]);

test('kids still reach their own pages', function (string $path) {
    $kid = createUserWithRole('child');

    $this->actingAs($kid)->get($path)->assertOk();
})->with(['/calendar', '/lists', '/chores', '/rewards', '/gallery', '/pets', '/school', '/books', '/games', '/games/sudoku', '/games/caper']);

test('parents still reach the pages kids lost', function (string $path) {
    $parent = createUserWithRole('parent');

    $this->actingAs($parent)->get($path)->assertOk();
})->with(['/recipes', '/cookbooks', '/meal-plans', '/contacts', '/memories', '/places', '/growth', '/health', '/health-records']);
