<?php

/*
|--------------------------------------------------------------------------
| Game night scores
|--------------------------------------------------------------------------
|
| The games that post to the family leaderboard (`game_scores`). The server only accepts a score for a game and level listed here and
| inside its min/max, so a typo or a curious kid can't fill the board with nonsense. `better` says which end wins: `lower` for times
| and guess counts, `higher` for points. `unit` only changes how the page prints a number (time = m:ss).
|
| A new game that keeps score: add it here, post with `postScore()` (resources/js/lib/gameScores.ts) and the board picks it up.
|
*/

return [
    'sudoku' => [
        'label' => 'Sudoku',
        'better' => 'lower',
        'unit' => 'time',
        'min' => 5,
        'max' => 14400,
        'levels' => ['mini' => 'Mini 4×4', 'kids' => 'Kids 6×6', 'easy' => 'Easy', 'medium' => 'Medium', 'hard' => 'Hard', 'expert' => 'Expert'],
    ],
    'caper' => [
        'label' => 'Cold case',
        'better' => 'lower',
        'unit' => 'time',
        'min' => 5,
        'max' => 14400,
        'levels' => ['junior' => 'Junior', 'easy' => 'Easy', 'medium' => 'Medium', 'hard' => 'Hard', 'expert' => 'Expert'],
    ],
    'wordsearch' => [
        'label' => 'Word search',
        'better' => 'lower',
        'unit' => 'time',
        'min' => 3,
        'max' => 7200,
        'levels' => ['easy' => 'Easy', 'medium' => 'Medium', 'hard' => 'Hard'],
    ],
    'wordguess' => [
        'label' => 'Word guess',
        'better' => 'lower',
        'unit' => 'guesses',
        'min' => 1,
        'max' => 6,
        'levels' => ['daily' => 'Daily word', 'practice' => 'Practice'],
    ],
    'minesweeper' => [
        'label' => 'Minesweeper',
        'better' => 'lower',
        'unit' => 'time',
        'min' => 2,
        'max' => 7200,
        'levels' => ['easy' => 'Easy', 'medium' => 'Medium', 'hard' => 'Hard'],
    ],
    '2048' => [
        'label' => '2048',
        'better' => 'higher',
        'unit' => 'points',
        'min' => 4,
        'max' => 3000000,
        'levels' => ['classic' => 'Classic'],
    ],
    'photopuzzle' => [
        'label' => 'Photo puzzle',
        'better' => 'lower',
        'unit' => 'time',
        'min' => 3,
        'max' => 7200,
        'levels' => [
            'slide3' => 'Slide 3×3', 'slide4' => 'Slide 4×4', 'slide5' => 'Slide 5×5',
            'swap3' => 'Swap 3×3', 'swap4' => 'Swap 4×4', 'swap5' => 'Swap 5×5',
        ],
    ],
    'crossword' => [
        'label' => 'Crossword',
        'better' => 'lower',
        'unit' => 'time',
        'min' => 10,
        'max' => 7200,
        'levels' => ['small' => 'Small', 'medium' => 'Medium', 'large' => 'Large'],
    ],
    'math' => [
        'label' => 'Math sprint',
        'better' => 'higher',
        'unit' => 'points',
        'min' => 1,
        'max' => 400,
        'levels' => ['add' => 'Adding', 'subtract' => 'Subtracting', 'times' => 'Times tables', 'mixed' => 'Mixed'],
    ],
];
