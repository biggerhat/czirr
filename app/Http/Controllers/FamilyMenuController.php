<?php

namespace App\Http\Controllers;

use App\Support\FamilyMenu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FamilyMenuController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'hidden' => ['present', 'array', 'max:60'],
            'hidden.*' => ['string', Rule::in(FamilyMenu::HIDEABLE)],
        ]);

        $owner = $request->user()->familyOwner();
        $owner->forceFill(['hidden_nav' => array_values(array_unique($data['hidden']))])->save();

        return response()->json(['hidden' => FamilyMenu::hidden($request->user())]);
    }
}
