<?php

namespace App\Http\Controllers;

use App\Models\ReportCardNote;
use App\Services\ReportCardService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** A printable week (or month) in review for each person: chores, school work, reading, and a parent's note. */
class ReportCardController extends Controller
{
    public function index(Request $request, ReportCardService $service): Response
    {
        $user = $request->user();
        $today = $user->localNow()->startOfDay();

        if ($request->filled('month') && preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month'))) {
            return $this->month($request, $service, $today);
        }

        $thisMonday = $today->copy()->startOfWeek(Carbon::MONDAY);

        $week = $thisMonday->copy();
        if ($request->filled('week') && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('week'))) {
            try {
                $week = Carbon::parse($request->query('week'), $user->timezone ?: 'UTC')->startOfWeek(Carbon::MONDAY)->startOfDay();
            } catch (\Throwable) {
            }
        }
        // Never the future, never absurdly far back.
        if ($week->gt($thisMonday)) {
            $week = $thisMonday->copy();
        }
        if ($week->lt($thisMonday->copy()->subWeeks(104))) {
            $week = $thisMonday->copy()->subWeeks(104);
        }

        return Inertia::render('report-card/Index', [
            'report' => $service->week($user, $week),
            'current' => $week->equalTo($thisMonday),
            'prev' => $week->copy()->subWeek()->toDateString(),
            'next' => $week->lt($thisMonday) ? $week->copy()->addWeek()->toDateString() : null,
            'canNote' => $user->can('chores.edit'),
        ]);
    }

    private function month(Request $request, ReportCardService $service, Carbon $today): Response
    {
        $user = $request->user();
        $thisMonth = $today->copy()->startOfMonth();

        try {
            $month = Carbon::createFromFormat('!Y-m', (string) $request->query('month'), $user->timezone ?: 'UTC')->startOfMonth();
        } catch (\Throwable) {
            $month = $thisMonth->copy();
        }
        $month = $month->gt($thisMonth) ? $thisMonth->copy() : $month;
        $month = $month->lt($thisMonth->copy()->subMonths(24)) ? $thisMonth->copy()->subMonths(24) : $month;

        return Inertia::render('report-card/Index', [
            'report' => $service->month($user, $month),
            'current' => $month->equalTo($thisMonth),
            'prev' => $month->copy()->subMonth()->format('Y-m'),
            'next' => $month->lt($thisMonth) ? $month->copy()->addMonth()->format('Y-m') : null,
            'canNote' => false,
        ]);
    }

    /** A parent's note on one person's week. An empty note removes it. */
    public function note(Request $request): JsonResponse
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        $d = $request->validate([
            'family_member_id' => ['required', 'integer', Rule::exists('family_members', 'id')->where('user_id', $ownerId)],
            'week_of' => ['required', 'date_format:Y-m-d'],
            'body' => ['nullable', 'string', 'max:500'],
        ]);

        $monday = Carbon::parse($d['week_of'])->startOfWeek(Carbon::MONDAY)->startOfDay();
        abort_if($monday->gt($user->localNow()->startOfWeek(Carbon::MONDAY)->startOfDay()), 422, 'That week has not happened yet.');

        $existing = ReportCardNote::where('user_id', $ownerId)->where('family_member_id', $d['family_member_id'])->whereCalendarDay('week_of', $monday->toDateString())->first();
        $body = trim((string) ($d['body'] ?? ''));

        if ($body === '') {
            $existing?->delete();

            return response()->json(['note' => null]);
        }

        $note = $existing ?? new ReportCardNote;
        $note->forceFill(['user_id' => $ownerId, 'family_member_id' => $d['family_member_id'], 'week_of' => $monday->toDateString(), 'body' => $body, 'author_id' => $user->id])->save();

        return response()->json(['note' => $body]);
    }
}
