<?php

use App\Models\FamilyMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;

function puzzleFamily(): array
{
    $owner = createAdminUser();
    $kid = User::factory()->create();
    $kid->assignRole('child');
    FamilyMember::factory()->create(['user_id' => $owner->id, 'linked_user_id' => $kid->id, 'name' => 'Pat', 'nickname' => null]);

    return [$owner, $kid];
}

function finishPuzzle(User $user, array $with = []): array
{
    return ['puzzle' => 'sudoku', 'date' => $user->localNow()->toDateString(), 'score' => 200, 'helped' => false, ...$with];
}

test('the family sees who finished today, and the first finish stands', function () {
    [$owner, $kid] = puzzleFamily();

    $this->actingAs($kid)->postJson('/games/today', finishPuzzle($kid))->assertNoContent();
    $this->actingAs($kid)->postJson('/games/today', finishPuzzle($kid, ['score' => 50]))->assertNoContent();

    $this->actingAs($owner)->get('/games/today')->assertOk()->assertInertia(fn ($page) => $page
        ->component('games/Today')
        ->has('players', 2)
        ->where('players', fn ($players) => collect($players)->firstWhere('id', $kid->id)['done'] === ['sudoku' => ['score' => 200, 'helped' => false]]
            && collect($players)->firstWhere('id', $kid->id)['streak'] === 1));
});

test('a streak counts days in a row and survives an unplayed today', function () {
    [$owner] = puzzleFamily();
    foreach ([1, 2, 4] as $ago) {
        DB::table('daily_finishes')->insert(['user_id' => $owner->id, 'player_id' => $owner->id, 'puzzle' => 'caper', 'played_on' => $owner->localNow()->subDays($ago)->toDateString(), 'score' => 10, 'helped' => false]);
    }

    $this->actingAs($owner)->get('/games/today')->assertInertia(fn ($page) => $page
        ->where('players', fn ($players) => collect($players)->firstWhere('id', $owner->id)['streak'] === 2));
});

test('another family is never listed and an old date is refused', function () {
    [$owner] = puzzleFamily();
    $stranger = createAdminUser();
    $this->actingAs($stranger)->postJson('/games/today', finishPuzzle($stranger))->assertNoContent();

    $this->actingAs($owner)->get('/games/today')->assertInertia(fn ($page) => $page
        ->where('players', fn ($players) => collect($players)->every(fn ($p) => $p['id'] !== $stranger->id && (array) $p['done'] === [])));

    $old = $owner->localNow()->subDays(3)->toDateString();
    $this->actingAs($owner)->postJson('/games/today', finishPuzzle($owner, ['date' => $old]))->assertStatus(422);
    $this->actingAs($owner)->postJson('/games/today', finishPuzzle($owner, ['puzzle' => 'chess']))->assertStatus(422);

    auth()->logout();
    $this->postJson('/games/today', finishPuzzle($owner))->assertUnauthorized();
});
