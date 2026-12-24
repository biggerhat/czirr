<?php

namespace App\Http\Controllers;

use App\Services\AddressLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class AddressController extends Controller
{
    public function check(Request $request, AddressLookup $lookup): JsonResponse
    {
        $q = $request->validate(['q' => ['required', 'string', 'min:5', 'max:200']])['q'];

        try {
            $matches = $lookup->check($q);
        } catch (RuntimeException) {
            return response()->json(['message' => 'The address check is busy right now. Try again in a moment, or keep it as typed.'], 503);
        }

        return $matches
            ? response()->json(['matches' => $matches])
            : response()->json(['message' => "We couldn't match that to a US street address. It's fine to keep it as typed."], 404);
    }
}
