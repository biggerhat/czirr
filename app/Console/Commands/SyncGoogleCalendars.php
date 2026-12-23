<?php

namespace App\Console\Commands;

use App\Models\GoogleCalendarConnection;
use App\Services\GoogleCalendarClient;
use App\Services\GoogleCalendarSync;
use Illuminate\Console\Command;

class SyncGoogleCalendars extends Command
{
    protected $signature = 'google:sync';

    protected $description = 'Two-way sync every connected Google calendar';

    public function handle(GoogleCalendarSync $sync): int
    {
        if (! GoogleCalendarClient::configured()) {
            return self::SUCCESS;
        }

        foreach (GoogleCalendarConnection::with('owner')->get() as $c) {
            try {
                $sync->sync($c);
            } catch (\Throwable) {
                // Recorded on the connection (last_error); one broken calendar never stops the rest.
            }
        }

        return self::SUCCESS;
    }
}
