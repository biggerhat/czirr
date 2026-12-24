<?php

namespace App\Http\Controllers;

use App\Http\Requests\Weather\WeatherLocationRequest;
use App\Services\WeatherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The family's weather (Open-Meteo): everyone reads it, `family.edit` chooses the location. */
class WeatherController extends Controller
{
    public function show(Request $request, WeatherService $weather): JsonResponse
    {
        $owner = $request->user()->familyOwner();

        return response()->json([
            'configured' => WeatherService::isConfigured($owner),
            'location' => $owner->weather_location,
            'unit' => $owner->weather_unit,
            'forecast' => $weather->forecast($request->user(), withTides: true),
        ]);
    }

    public function search(Request $request, WeatherService $weather): JsonResponse
    {
        abort_unless($request->user()->can('family.edit'), 403);
        $q = trim((string) $request->validate(['q' => ['required', 'string', 'min:2', 'max:80']])['q']);

        return response()->json(['results' => $weather->search($q)]);
    }

    public function update(WeatherLocationRequest $request): JsonResponse
    {
        $d = $request->validated();
        $request->user()->familyOwner()->forceFill([
            'weather_location' => $d['location'],
            'weather_lat' => round((float) $d['lat'], 2),
            'weather_lon' => round((float) $d['lon'], 2),
            'weather_unit' => $d['unit'],
        ])->save();

        return $this->show($request, app(WeatherService::class));
    }

    public function destroy(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('family.edit'), 403);
        $request->user()->familyOwner()->forceFill(['weather_location' => null, 'weather_lat' => null, 'weather_lon' => null])->save();

        return response()->json(['configured' => false]);
    }
}
