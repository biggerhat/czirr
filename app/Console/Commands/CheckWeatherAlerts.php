<?php

namespace App\Console\Commands;

use App\Models\FamilyMember;
use App\Models\User;
use App\Notifications\PushAlert;
use App\Services\WeatherAlerts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** Every 15 minutes: refresh NWS severe warnings for each family with a weather location and push each new one once to everybody. */
class CheckWeatherAlerts extends Command
{
    protected $signature = 'weather:alerts';

    protected $description = 'Push new severe-weather warnings for families with a weather location';

    public function handle(WeatherAlerts $alerts): int
    {
        $sent = 0;

        User::whereNotNull('weather_lat')->whereNotNull('weather_lon')->each(function (User $owner) use ($alerts, &$sent) {
            $people = User::whereIn('id', FamilyMember::where('user_id', $owner->id)->whereNotNull('linked_user_id')->pluck('linked_user_id'))
                ->get()->push($owner)->unique('id');

            foreach ($alerts->refresh($owner) as $a) {
                // Once per warning per family; the key outlives the warning itself.
                if (! Cache::add("wx-sent:{$owner->id}:".md5($a['id']), 1, now()->addDays(2))) {
                    continue;
                }
                foreach ($people as $person) {
                    $person->notify(new PushAlert(
                        title: $a['event'].' for '.($owner->weather_location ?: 'your area'),
                        body: $a['headline'],
                        url: '/dashboard',
                        tag: 'wx-'.md5($a['id']),
                    ));
                    $sent++;
                }
            }
        });

        $this->info("Sent {$sent} weather alert(s).");

        return self::SUCCESS;
    }
}
