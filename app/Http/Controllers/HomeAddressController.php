<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The family's home address, stored on the owner like the weather location. It is only ever used to say how far a
 * place is (straight line, rough drive time); nothing else reads it and nothing is sent anywhere when it is saved:
 * the coordinates come from the "Check address" lookup the person already approved.
 */
class HomeAddressController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $d = $request->validate([
            'address' => ['required', 'string', 'max:255'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lon' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $request->user()->familyOwner()->forceFill([
            'home_address' => $d['address'],
            'home_lat' => round((float) $d['lat'], 6),
            'home_lon' => round((float) $d['lon'], 6),
        ])->save();

        return response()->json(['address' => $d['address']]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $request->user()->familyOwner()->forceFill(['home_address' => null, 'home_lat' => null, 'home_lon' => null])->save();

        return response()->json(null, 204);
    }
}
