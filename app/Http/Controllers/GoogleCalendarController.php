<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\GoogleCalendarConnection;
use App\Services\GoogleCalendarClient;
use App\Services\GoogleCalendarSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Connect the family's Google calendar for two-way sync. One connection per family; family.edit manages it. */
class GoogleCalendarController extends Controller
{
    public function index(Request $request): Response
    {
        $c = GoogleCalendarConnection::where('user_id', $request->user()->familyOwnerId())->first();

        return Inertia::render('calendar/Google', [
            'configured' => GoogleCalendarClient::configured(),
            'redirectUri' => GoogleCalendarClient::redirectUri(),
            'canManage' => $request->user()->can('family.edit'),
            'connection' => $c ? [
                'email' => $c->google_email,
                'last_synced_at' => $c->last_synced_at?->toIso8601String(),
                'last_error' => $c->last_error,
            ] : null,
        ]);
    }

    public function connect(Request $request, GoogleCalendarClient $google): RedirectResponse
    {
        abort_unless(GoogleCalendarClient::configured(), 404);

        $state = Str::random(40);
        $request->session()->put('google_state', $state);

        return redirect()->away($google->authUrl($state));
    }

    public function callback(Request $request, GoogleCalendarClient $google, GoogleCalendarSync $sync): RedirectResponse
    {
        abort_unless(GoogleCalendarClient::configured(), 404);

        $expected = $request->session()->pull('google_state');
        if (! $expected || ! hash_equals($expected, (string) $request->query('state')) || $request->query('error') || ! $request->query('code')) {
            return redirect('/calendar/google')->with('status', 'Google sign-in was cancelled.');
        }

        try {
            $tokens = $google->exchange((string) $request->query('code'));
        } catch (\Throwable $e) {
            return redirect('/calendar/google')->with('status', $e->getMessage());
        }

        $user = $request->user();
        $connection = GoogleCalendarConnection::where('user_id', $user->familyOwnerId())->first() ?? new GoogleCalendarConnection;
        $connection->user_id = $user->familyOwnerId();
        $connection->refresh_token = $tokens['refresh_token'];
        $connection->connected_by = $user->id;
        $connection->google_email = $tokens['email'];
        $connection->sync_token = null;
        $connection->last_error = null;
        $connection->save();

        try {
            $sync->sync($connection);
        } catch (\Throwable) {
            // The page shows last_error; connecting itself worked.
        }

        return redirect('/calendar/google')->with('status', 'Google Calendar connected.');
    }

    public function sync(Request $request, GoogleCalendarSync $sync): RedirectResponse
    {
        $c = GoogleCalendarConnection::where('user_id', $request->user()->familyOwnerId())->firstOrFail();

        try {
            $r = $sync->sync($c);
        } catch (\Throwable) {
            return back()->with('status', 'Sync did not finish. See the message below.');
        }

        return back()->with('status', "Synced: {$r['pulled']} from Google, {$r['pushed']} sent, ".($r['removed'] + $r['deleted']).' removed.');
    }

    public function destroy(Request $request, GoogleCalendarClient $google): RedirectResponse
    {
        $ownerId = $request->user()->familyOwnerId();
        $c = GoogleCalendarConnection::where('user_id', $ownerId)->firstOrFail();

        $google->revoke($c);
        DB::transaction(function () use ($c, $ownerId) {
            // Keep every event, just forget the link to Google.
            Event::where('user_id', $ownerId)->whereNotNull('google_event_id')
                ->update(['google_event_id' => null, 'google_etag' => null, 'google_synced_at' => null]);
            DB::table('google_calendar_deletions')->where('user_id', $ownerId)->delete();
            $c->delete();
        });

        return redirect('/calendar/google')->with('status', 'Google Calendar disconnected. Your events were kept.');
    }
}
