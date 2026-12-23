<?php

namespace App\Http\Controllers;

use App\Models\Vehicle;
use App\Services\VehicleLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** NHTSA look-ups for the vehicles page: decode a VIN, and check a vehicle's open safety recalls. */
class VehicleLookupController extends Controller
{
    public function vin(string $vin, VehicleLookup $lookup): JsonResponse
    {
        abort_unless(VehicleLookup::validVin($vin), 422, 'A VIN is 17 letters and numbers (no I, O or Q).');

        try {
            $found = $lookup->decodeVin($vin);
        } catch (RuntimeException) {
            return response()->json(['message' => 'The VIN lookup is busy right now. Try again in a moment, or type the details in.'], 503);
        }

        return $found
            ? response()->json($found)
            : response()->json(['message' => "We couldn't read that VIN. Check it, or type the details in."], 404);
    }

    public function recalls(Request $request, Vehicle $vehicle, VehicleLookup $lookup): JsonResponse
    {
        abort_unless($vehicle->user_id === $request->user()->familyOwnerId(), 403);
        if (! $vehicle->make || ! $vehicle->model || ! $vehicle->year) {
            return response()->json(['message' => 'Add the make, model and year (or look up the VIN) to check for recalls.'], 422);
        }

        try {
            $list = $lookup->recalls($vehicle->make, $vehicle->model, $vehicle->year);
        } catch (RuntimeException) {
            return response()->json(['message' => 'The recall check is busy right now. Try again in a moment.'], 503);
        }

        return response()->json(['recalls' => $list, 'checked' => $request->user()->localNow()->toDateString()]);
    }
}
