<?php

namespace App\Http\Controllers;

use App\Models\ProblemReport;
use App\Notifications\PushAlert;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Something looks wrong": anyone in the family can leave a short note about the page they are on, so a bug report
 * arrives with the page and date attached instead of "the thing from yesterday". Admins (roles.manage) read and
 * clear them on the System health page. Plain text only; the address keeps the path but never the query string
 * (which can hold search words), and the device is just the browser's own short description.
 */
class ProblemReportController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $d = $request->validate([
            'note' => ['required', 'string', 'min:3', 'max:1000'],
            'path' => ['required', 'string', 'max:255', 'starts_with:/'],
        ]);

        $report = new ProblemReport([
            'path' => explode('?', explode('#', $d['path'])[0])[0],
            'note' => trim($d['note']),
            'device' => mb_substr((string) $request->userAgent(), 0, 160) ?: null,
        ]);
        $report->user_id = $user->familyOwnerId();
        $report->reporter_id = $user->id;
        $report->save();

        // Tell the people who run the app (the owner, unless they are the one reporting).
        $owner = $user->familyOwner();
        if ($owner->id !== $user->id && $owner->can('roles.manage')) {
            $owner->notify(new PushAlert('Something looks wrong', "{$user->name}: ".mb_substr($report->note, 0, 120), '/admin/health', 'problem-report'));
        }

        return response()->json(['id' => $report->id], 201);
    }

    public function resolve(Request $request, ProblemReport $report): JsonResponse
    {
        abort_unless($report->user_id === $request->user()->familyOwnerId(), 404);
        $report->forceFill(['resolved_at' => $report->resolved_at ? null : now()])->save();

        return response()->json(['resolved' => $report->resolved_at !== null]);
    }

    public function destroy(Request $request, ProblemReport $report): JsonResponse
    {
        abort_unless($report->user_id === $request->user()->familyOwnerId(), 404);
        $report->delete();

        return response()->json(null, 204);
    }
}
