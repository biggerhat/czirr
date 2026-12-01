<?php

use App\Enums\ListType;
use App\Models\FamilyList;
use App\Models\Recipe;
use App\Models\RecipeTag;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function ownedRecipe(User $user, array $attrs = []): Recipe
{
    $recipe = Recipe::factory()->create(['user_id' => $user->id, ...$attrs]);

    return $recipe;
}

test('a recipe photo can be uploaded, streamed privately to the family and removed', function () {
    $user = createAdminUser();
    $recipe = ownedRecipe($user);

    $url = $this->actingAs($user)->post("/recipes/{$recipe->id}/photo", ['photo' => UploadedFile::fake()->image('card.jpg')])
        ->assertCreated()->json('photo_url');
    expect($url)->toStartWith("/recipes/{$recipe->id}/photo");

    $recipe->refresh();
    Storage::disk(config('gallery.disk'))->assertExists($recipe->photo_path);
    expect($recipe->toArray())->not->toHaveKey('photo_path');

    $this->actingAs($user)->get($url)->assertOk();

    $stranger = createAdminUser();
    $this->actingAs($stranger)->get($url)->assertForbidden();
    $this->actingAs($stranger)->post("/recipes/{$recipe->id}/photo", ['photo' => UploadedFile::fake()->image('x.jpg')])->assertForbidden();

    $path = $recipe->photo_path;
    $this->actingAs($user)->delete("/recipes/{$recipe->id}/photo")->assertNoContent();
    Storage::disk(config('gallery.disk'))->assertMissing($path);
    expect($recipe->fresh()->photo_url)->toBeNull();
});

test('deleting a recipe removes its photo file', function () {
    $user = createAdminUser();
    $recipe = ownedRecipe($user);
    $this->actingAs($user)->post("/recipes/{$recipe->id}/photo", ['photo' => UploadedFile::fake()->image('c.jpg')]);
    $path = $recipe->fresh()->photo_path;

    $recipe->fresh()->delete();

    Storage::disk(config('gallery.disk'))->assertMissing($path);
});

test('save a copy duplicates the recipe with its tags and opens it for editing', function () {
    $user = createAdminUser();
    $recipe = ownedRecipe($user, ['name' => 'Lasagna', 'instructions' => '<p>Layer.</p>']);
    $tag = RecipeTag::create(['name' => 'Dinner', 'user_id' => $user->id]);
    $recipe->tags()->attach($tag);

    $res = $this->actingAs($user)->post("/recipes/{$recipe->id}/duplicate");

    $copy = Recipe::where('name', 'Lasagna (copy)')->first();
    $res->assertRedirect(route('recipes.edit', $copy));
    expect($copy->instructions)->toBe('<p>Layer.</p>')->and($copy->tags->pluck('name')->all())->toBe(['Dinner'])->and($copy->photo_path)->toBeNull();

    $stranger = createAdminUser();
    $this->actingAs($stranger)->post("/recipes/{$recipe->id}/duplicate")->assertForbidden();
});

test('ingredients go onto a grocery list, leaving off pantry staples and what is already waiting', function () {
    $user = createAdminUser();
    $recipe = ownedRecipe($user, ['name' => 'Pancakes']);
    $this->actingAs($user)->postJson('/pantry', ['name' => 'Salt'])->assertCreated();

    $list = new FamilyList(['name' => 'Weekly shop', 'type' => ListType::Grocery, 'visibility' => \App\Enums\ListVisibility::Everyone]);
    $list->user_id = $user->id;
    $list->save();
    $list->items()->create(['name' => 'Eggs', 'position' => 0]);

    $res = $this->actingAs($user)->postJson("/recipes/{$recipe->id}/add-to-list", [
        'list_id' => $list->id,
        'items' => [
            ['name' => 'Flour', 'quantity' => '3 cups'],
            ['name' => 'Salt', 'quantity' => '1 tsp'],
            ['name' => 'eggs', 'quantity' => '4'],
        ],
    ])->assertOk();

    expect($res->json('added'))->toBe(1)->and($res->json('skipped'))->toBe(['Salt']);
    expect($list->items()->pluck('name')->all())->toEqual(['Eggs', 'Flour']);

    // No list chosen → a new Groceries list is started.
    $new = $this->actingAs($user)->postJson("/recipes/{$recipe->id}/add-to-list", ['items' => [['name' => 'Milk']]])->assertOk();
    expect(FamilyList::find($new->json('list_id'))->name)->toBe('Groceries');
});

test('another family cannot shop from my recipe or write to my lists', function () {
    $user = createAdminUser();
    $recipe = ownedRecipe($user);
    $stranger = createAdminUser();

    $this->actingAs($stranger)->postJson("/recipes/{$recipe->id}/add-to-list", ['items' => [['name' => 'x']]])->assertForbidden();
});
