<?php

namespace App\Http\Controllers;

use App\Services\ReportCardService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A printable week-in-review for each person (chores, school work, reading). */
class ReportCardController extends Controller
{
    public function index(Request $request, ReportCardService $service): Response
    {
        $user = $request->user();
        $today = $user->localNow()->startOfDay();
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

        $report = $service->week($user, $week);

        return Inertia::render('report-card/Index', [
            'report' => $report,
            'current' => $week->equalTo($thisMonday),
            'prev' => $week->copy()->subWeek()->toDateString(),
            'next' => $week->lt($thisMonday) ? $week->copy()->addWeek()->toDateString() : null,
        ]);
    }
}
