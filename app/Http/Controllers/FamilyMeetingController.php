<?php

namespace App\Http\Controllers;

use App\Models\FamilyMeeting;
use App\Services\FamilyMeetingService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The weekly family meeting page: the week at a glance plus shared notes. Reuses family.view / family.edit. */
class FamilyMeetingController extends Controller
{
    public function __construct(private FamilyMeetingService $service) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $request->validate(['week' => ['nullable', 'date_format:Y-m-d']]);

        $today = $user->localNow()->startOfDay();
        // Default to the coming week from Friday on (that's when families plan it), otherwise this one.
        $default = $today->copy()->startOfWeek(Carbon::MONDAY);
        if ($today->dayOfWeekIso >= 5) {
            $default->addWeek();
        }
        $weekStart = $request->query('week')
            ? Carbon::parse($request->query('week'), $user->timezone ?: 'UTC')->startOfWeek(Carbon::MONDAY)
            : $default;

        $meeting = FamilyMeeting::where('user_id', $user->familyOwnerId())->whereCalendarDay('week_of', $weekStart->toDateString())->first();

        return Inertia::render('meeting/Index', [
            'week_of' => $weekStart->toDateString(),
            'week_label' => $weekStart->format('M j').' – '.$weekStart->copy()->addDays(6)->format('M j, Y'),
            'prev' => $weekStart->copy()->subWeek()->toDateString(),
            'next' => $weekStart->copy()->addWeek()->toDateString(),
            ...$this->service->week($user, $weekStart),
            'notes' => $meeting?->notes ?? '',
            'can' => [
                'edit' => $user->can('family.edit'),
                'events' => $user->can('events.view'),
                'meals' => $user->can('meal-plans.view'),
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'week_of' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:10000'],
        ]);
        $weekOf = Carbon::parse($data['week_of'])->startOfWeek(Carbon::MONDAY)->toDateString();

        // Date columns are stored with a time part on some drivers, so look the week up by calendar day, not `=`.
        $ownerId = $request->user()->familyOwnerId();
        $meeting = FamilyMeeting::where('user_id', $ownerId)->whereCalendarDay('week_of', $weekOf)->first() ?? new FamilyMeeting;
        $meeting->forceFill(['user_id' => $ownerId, 'week_of' => $weekOf, 'notes' => $data['notes'] ?? null, 'updated_by' => $request->user()->id])->save();

        return response()->json(['saved' => true]);
    }
}
