<?php

namespace App\Http\Controllers;

use App\Services\DrugLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** Completes a medicine name while typing (RxNorm). Only the typed text leaves the server. */
class DrugLookupController extends Controller
{
    public function suggest(Request $request, DrugLookup $lookup): JsonResponse
    {
        $q = (string) $request->validate(['q' => ['required', 'string', 'max:60']])['q'];

        try {
            return response()->json(['drugs' => $lookup->suggest($q)]);
        } catch (RuntimeException) {
            return response()->json(['message' => 'Name suggestions are busy right now. You can type the name in.'], 503);
        }
    }
}
