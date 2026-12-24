<?php

namespace App\Http\Controllers;

use App\Models\Medication;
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

    /** "About this medicine": MedlinePlus's plain-language page for a medication on the list. */
    public function about(Request $request, Medication $medication, DrugLookup $lookup): JsonResponse
    {
        abort_unless($medication->user_id === $request->user()->familyOwnerId(), 403);

        try {
            $info = $lookup->about($medication->name);
        } catch (RuntimeException) {
            return response()->json(['message' => 'The medicine information service is busy right now. Try again in a moment.'], 503);
        }

        return $info
            ? response()->json($info)
            : response()->json(['message' => "MedlinePlus has no page for \"{$medication->name}\". Try the generic name, or ask your pharmacist."], 404);
    }
}
