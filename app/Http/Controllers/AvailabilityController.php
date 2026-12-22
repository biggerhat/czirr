<?php

namespace App\Http\Controllers;

use App\Models\FamilyMember;
use App\Services\Availability;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** "Is anyone already busy?" and "when is everyone free?" — read-only, scoped to the family. */
class AvailabilityController extends Controller
{
    public function __construct(private Availability $availability) {}

    /** Warn about overlaps while an event is being typed in. */
    public function conflicts(Request $request): JsonResponse
    {
        $ownerId = $request->user()->familyOwnerId();
        $data = $request->validate([
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after:start'],
            'member_ids' => ['required', 'array', 'max:30'],
            'member_ids.*' => ['integer', Rule::exists('family_members', 'id')->where('user_id', $ownerId)],
            'exclude' => ['nullable', 'integer'],
            'timezone' => ['nullable', 'timezone:all'],
        ]);

        $tz = $data['timezone'] ?? $request->user()->timezone ?: 'UTC';
        $from = Carbon::parse($data['start'], $tz)->utc();
        $to = Carbon::parse($data['end'], $tz)->utc();
        abort_if($from->diffInDays($to) > 14, 422, 'Range too large.');

        $busy = $this->availability->busy($ownerId, $data['member_ids'], $from, $to, $data['exclude'] ?? null, $tz);

        return response()->json(['conflicts' => array_map(fn ($b) => [
            'title' => $b['title'],
            'starts_at' => $b['starts_at']->toIso8601String(),
            'ends_at' => $b['ends_at']->toIso8601String(),
            'people' => $b['people'],
        ], array_slice($busy, 0, 5))]);
    }

    /** Suggest times when every chosen person is free. */
    public function freeTimes(Request $request): JsonResponse
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        $data = $request->validate([
            'member_ids' => ['required', 'array', 'min:1', 'max:30'],
            'member_ids.*' => ['integer', Rule::exists('family_members', 'id')->where('user_id', $ownerId)],
            'minutes' => ['required', 'integer', 'min:15', 'max:480'],
            'days' => ['nullable', 'integer', 'min:1', 'max:14'],
            'from_hour' => ['nullable', 'integer', 'min:5', 'max:22'],
            'to_hour' => ['nullable', 'integer', 'min:6', 'max:23', 'gt:from_hour'],
            'timezone' => ['nullable', 'timezone:all'],
        ]);

        $tz = $data['timezone'] ?? $user->timezone ?: 'UTC';
        $slots = $this->availability->freeSlots(
            $ownerId, $data['member_ids'], Carbon::now($tz), $data['days'] ?? 7, $data['minutes'],
            $data['from_hour'] ?? 8, $data['to_hour'] ?? 21, $tz,
        );

        return response()->json([
            'slots' => $slots,
            'members' => FamilyMember::where('user_id', $ownerId)->whereIn('id', $data['member_ids'])->pluck('name'),
        ]);
    }
}
