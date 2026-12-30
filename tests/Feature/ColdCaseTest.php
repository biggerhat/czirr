<?php

// The cases are made in the browser (resources/js/lib/whodunit.ts, checked by `npm run check:games`); the server serves the page
// and keeps the times.
test('the cold case page opens for parents and kids but not for guests', function () {
    $this->actingAs(createUserWithRole('parent'))->get('/games/caper')->assertOk();
    $this->actingAs(createUserWithRole('child'))->get('/games/caper')->assertOk();

    auth()->logout();
    $this->get('/games/caper')->assertRedirect('/login');
});

test('a cold case time reaches the family board', function () {
    $this->actingAs(createUserWithRole('parent'))
        ->postJson('/games/scores', ['game' => 'caper', 'level' => 'junior', 'score' => 90])
        ->assertCreated();
});
