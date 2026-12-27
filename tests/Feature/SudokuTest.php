<?php

// The puzzles are made in the browser (resources/js/lib/sudoku.ts, checked by `npm run check:sudoku`); the server only serves the page.
test('the sudoku page opens for parents and kids but not for guests', function () {
    $parent = createUserWithRole('parent');
    $this->actingAs($parent)->get('/games/sudoku')->assertOk();

    $kid = createUserWithRole('child');
    $this->actingAs($kid)->get('/games/sudoku')->assertOk();

    auth()->logout();
    $this->get('/games/sudoku')->assertRedirect('/login');
});
