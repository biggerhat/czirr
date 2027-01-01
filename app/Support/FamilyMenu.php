<?php

namespace App\Support;

use App\Models\User;

/**
 * The family's own menu: pages the whole household has chosen to hide because they don't use them.
 * Stored on the family owner (`users.hidden_nav`, a list of hrefs) and edited by people with `family.edit`.
 * Presentation only, like NavPrefs and kid mode: permissions still decide what anyone can open, and a hidden
 * page still works from a link or Ctrl+K. Keep HIDEABLE in step with resources/js/lib/navItems.ts (sidebar entries)
 * and resources/js/lib/sections.ts (hub tabs). The dashboard, calendar and the hub anchors (Chores, Game night,
 * Family members) can't be hidden so there is always somewhere to start.
 */
class FamilyMenu
{
    public const HIDEABLE = [
        // sidebar entries
        '/gatherings', '/books', '/my-day', '/board', '/lists', '/rides', '/display', '/meal-plans', '/recipes', '/pantry',
        '/pets', '/contacts', '/gallery', '/budgeting', '/maintenance', '/vehicles', '/year-in-review', '/whats-new',
        // hub tabs
        '/scoreboard', '/report-card', '/movement', '/checklist', '/rewards', '/savings', '/yahtzee', '/games/duels', '/games/trivia', '/games/caper', '/games/today', '/games/spelling', '/games/nature', '/games/sudoku', '/games/wordsearch', '/games/wordguess', '/games/minesweeper', '/games/2048', '/games/math', '/games/leaderboard', '/games/photopuzzle', '/games/crossword', '/games/scavenger', '/games/memory',
        '/meeting', '/info', '/memories', '/school', '/gifts', '/places', '/documents', '/vault', '/growth', '/health-records', '/health',
    ];

    /** @return list<string> */
    public static function hidden(?User $user): array
    {
        /** @var mixed $raw */
        $raw = $user?->familyOwner()->hidden_nav;

        return collect(is_array($raw) ? $raw : [])
            ->filter(fn ($h) => is_string($h) && in_array($h, self::HIDEABLE, true))
            ->unique()->values()->all();
    }
}
