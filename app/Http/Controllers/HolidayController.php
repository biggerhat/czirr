<?php

namespace App\Http\Controllers;

use App\Services\HolidayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

/** Which country's public holidays the family calendar shows (family.edit); null = none. */
class HolidayController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(['country' => ['nullable', 'string', Rule::in(HolidayService::COUNTRIES)]]);
        $owner = $request->user()->familyOwner();
        $owner->forceFill(['holiday_country' => $data['country'] ?? null])->save();

        // The calendar feed caches its JSON per version; a new country must show straight away.
        Cache::increment("calendar:v:{$owner->id}") ?: Cache::forever("calendar:v:{$owner->id}", 1);

        return response()->json(['country' => $owner->holiday_country]);
    }
}
