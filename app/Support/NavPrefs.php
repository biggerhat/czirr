<?php

namespace App\Support;

use App\Models\User;

/**
 * Per-person menu choices: "simple menu" (only the everyday places) and the phone's bottom tabs.
 * Presentation only — permissions still decide what a person can open.
 */
class NavPrefs
{
    /** Pages that may be pinned as a bottom tab (the phone shows up to four plus "More"). */
    public const TABS = ['/dashboard', '/calendar', '/my-day', '/lists', '/chores', '/gallery', '/recipes', '/meal-plans', '/budgeting', '/memories', '/pets'];

    public const MAX_TABS = 4;

    /** @return array{simple: bool, tabs: list<string>} */
    public static function for(?User $user): array
    {
        /** @var mixed $raw the column is cast to array, but may hold anything older code wrote */
        $raw = $user?->nav_prefs;
        $tabs = collect(is_array($raw) ? ($raw['tabs'] ?? []) : [])
            ->filter(fn ($t) => in_array($t, self::TABS, true))
            ->unique()->take(self::MAX_TABS)->values()->all();

        return ['simple' => (bool) (is_array($raw) ? ($raw['simple'] ?? false) : false), 'tabs' => $tabs];
    }
}
