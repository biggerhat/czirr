<?php

namespace App\Http\Controllers;

use App\Models\Medication;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Buttons on a push notification ("Mark given"). The URL is signed, expires after a few hours and names the person
 * it was made for, so the action runs with *their* permissions and family. It only ever sets the end result
 * (given), so a double tap or a repeat does nothing new. There is no session: the service worker posts it.
 */
class PushActionController extends Controller
{
    public function dose(Request $request, int $id, int $user): JsonResponse
    {
        $time = (string) $request->query('time', '');
        $person = User::find($user);
        $med = Medication::find($id);

        abort_if($person === null || $med === null, 404);
        abort_unless($person->can('growth.create') && $med->user_id === $person->familyOwnerId(), 403);
        abort_unless(in_array($time, $med->times, true), 422);

        $today = $person->localNow()->toDateString();
        if (! $med->doses()->whereCalendarDay('scheduled_on', $today)->where('time', $time)->exists()) {
            $dose = $med->doses()->make(['scheduled_on' => $today, 'time' => $time, 'given_at' => now()]);
            $dose->user_id = $med->user_id;
            $dose->given_by = $person->id;
            try {
                $dose->save();
            } catch (UniqueConstraintViolationException) {
                // Someone logged it a moment ago: that is the outcome we wanted.
            }
        }

        return response()->json(['given' => true]);
    }
}
