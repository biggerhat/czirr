<?php

namespace App\Services;

use App\Enums\ListType;
use App\Enums\ListVisibility;
use App\Models\FamilyList;
use App\Models\PantryItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Turns a stretch of the meal plan into a grocery list (merging ingredients, skipping pantry staples). */
class GroceryListGenerator
{
    /**
     * @param  Collection<int, \App\Models\MealPlanEntry>  $entries  entries with `recipe` loaded
     * @return array{0: int, 1: array<string, mixed>} HTTP status and JSON payload
     */
    public function generate(User $user, Collection $entries, Carbon $startDate, Carbon $endDate, string $mode): array
    {
        $allIngredients = [];
        foreach ($entries as $entry) {
            $ingredients = $entry->recipe->ingredients ?? [];
            foreach ($ingredients as $ingredient) {
                if (! empty($ingredient['name'])) {
                    $allIngredients[] = $ingredient;
                }
            }
        }

        if (empty($allIngredients)) {
            return [422, [
                'message' => 'No recipe ingredients found in this period.',
            ]];
        }

        // Skip staples the family always has at home (exact match after normalising).
        $staples = PantryItem::where('user_id', $user->familyOwnerId())->pluck('name_key')->flip();
        $skipped = [];
        $allIngredients = array_values(array_filter($allIngredients, function ($ingredient) use ($staples, &$skipped) {
            if ($staples->has(PantryItem::normalize($ingredient['name']))) {
                $skipped[mb_strtolower(trim($ingredient['name']))] = trim($ingredient['name']);

                return false;
            }

            return true;
        }));

        if (empty($allIngredients)) {
            return [422, [
                'message' => 'Everything you need is already in your pantry — nothing to buy.',
            ]];
        }

        if ($skipped) {
            session()->flash('status', 'Left off '.count($skipped).' pantry staple'.(count($skipped) === 1 ? '' : 's').': '.implode(', ', array_values($skipped)).'.');
        }

        $merged = $this->mergeIngredients($allIngredients);

        $listName = $this->groceryListName($startDate, $endDate);

        $ownerId = $user->familyOwnerId();

        // Check for an existing grocery list with the same name
        $existing = FamilyList::where('user_id', $ownerId)
            ->where('name', $listName)
            ->where('type', ListType::Grocery)
            ->first();

        if ($existing && $mode === 'create') {
            return [409, [
                'conflict' => true,
                'existing_id' => $existing->id,
                'message' => 'A grocery list for this period already exists.',
            ]];
        }

        if ($existing && $mode === 'replace') {
            $existing->items()->delete();
            $existing->items()->createMany($merged);

            return [200, $this->summary($existing->id, $merged, $skipped, $entries)];
        }

        $list = new FamilyList([
            'name' => $listName,
            'type' => ListType::Grocery,
            'visibility' => ListVisibility::Everyone,
        ]);
        $list->user_id = $ownerId;
        $list->save();

        $list->items()->createMany($merged);

        return [201, $this->summary($list->id, $merged, $skipped, $entries)];
    }

    /**
     * What the person sees once the list exists: how much is on it, which staples were left off and
     * how many planned meals contributed (so "3 meals, 14 things" tells them the plan was understood).
     *
     * @param  list<array<string, mixed>>  $merged
     * @param  array<string, string>  $skipped
     * @param  Collection<int, \App\Models\MealPlanEntry>  $entries
     * @return array<string, mixed>
     */
    private function summary(int $id, array $merged, array $skipped, Collection $entries): array
    {
        return [
            'id' => $id,
            'items' => count($merged),
            'meals' => $entries->count(),
            'skipped' => array_values($skipped),
        ];
    }

    private function groceryListName(Carbon $start, Carbon $end): string
    {
        $sMonth = $start->format('M');
        $eMonth = $end->format('M');
        $sDay = $start->day;
        $eDay = $end->day;
        $dateRange = $sMonth === $eMonth
            ? "{$sMonth} {$sDay}–{$eDay}"
            : "{$sMonth} {$sDay}–{$eMonth} {$eDay}";

        return "Groceries – {$dateRange}";
    }

    /**
     * Merge duplicate ingredients by name, aggregating quantities.
     */
    private function mergeIngredients(array $ingredients): array
    {
        $groups = [];

        foreach ($ingredients as $ingredient) {
            $key = mb_strtolower(trim($ingredient['name']));
            $groups[$key][] = $ingredient;
        }

        $result = [];
        $position = 0;

        foreach ($groups as $items) {
            $name = trim($items[0]['name']);
            $notes = [];
            $quantities = [];

            foreach ($items as $item) {
                $qty = isset($item['quantity']) ? trim((string) $item['quantity']) : '';
                $unit = isset($item['unit']) ? trim($item['unit']) : '';

                if ($qty !== '' || $unit !== '') {
                    $quantities[] = ['qty' => $qty, 'unit' => $unit];
                }

                if (! empty($item['notes'])) {
                    $notes[] = trim($item['notes']);
                }
            }

            $quantityStr = '';
            if (! empty($quantities)) {
                // Check if all share the same unit and have numeric quantities
                $units = array_unique(array_column($quantities, 'unit'));
                $allNumeric = count($quantities) > 0;
                foreach ($quantities as $q) {
                    if (! is_numeric($q['qty'])) {
                        $allNumeric = false;
                        break;
                    }
                }

                if (count($units) === 1 && $allNumeric) {
                    $total = array_sum(array_column($quantities, 'qty'));
                    // Format without trailing zeros for whole numbers
                    $formatted = fmod($total, 1) == 0 ? (int) $total : $total;
                    $unit = $units[0];
                    $quantityStr = $unit !== '' ? "{$formatted} {$unit}" : (string) $formatted;
                } else {
                    $parts = [];
                    foreach ($quantities as $q) {
                        $part = $q['qty'];
                        if ($q['unit'] !== '') {
                            $part .= ($part !== '' ? ' ' : '').$q['unit'];
                        }
                        if ($part !== '') {
                            $parts[] = $part;
                        }
                    }
                    $quantityStr = implode(', ', $parts);
                }
            }

            $result[] = [
                'name' => $name,
                'quantity' => $quantityStr !== '' ? $quantityStr : null,
                'notes' => ! empty($notes) ? implode('; ', array_unique($notes)) : null,
                'position' => $position++,
                'is_completed' => false,
            ];
        }

        return $result;
    }
}
