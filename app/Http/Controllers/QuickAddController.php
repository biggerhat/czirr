<?php

namespace App\Http\Controllers;

use App\Models\FamilyList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What the global "+" sheet needs to offer: the lists this person can add to. */
class QuickAddController extends Controller
{
    public function options(Request $request): JsonResponse
    {
        $user = $request->user();

        $lists = $user->can('lists.edit')
            ? FamilyList::visibleTo($user)
                ->orderByDesc('is_pinned')->orderByDesc('updated_at')
                ->limit(60)->get(['id', 'name', 'type'])
                ->map(fn (FamilyList $l) => ['id' => $l->id, 'name' => $l->name, 'type' => $l->type->value])
                ->values()
            : collect();

        return response()->json(['lists' => $lists]);
    }
}
