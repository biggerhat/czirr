<?php

namespace App\Services;

use App\Models\Ride;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class RideSchedule
{
    /**
     * Every ride occurrence from $from for $days days, with the driver for that date
     * (a per-date override beats the ride's default driver).
     *
     * @return Collection<int, array{ride: Ride, date: string, time: string, driver_member_id: int|null, overridden: bool}>
     */
    public function occurrences(int $ownerId, CarbonInterface $from, int $days = 14): Collection
    {
        $rides = Ride::where('user_id', $ownerId)->with(['overrides', 'rider'])->get();
        $out = collect();

        for ($i = 0; $i < $days; $i++) {
            $date = $from->copy()->addDays($i)->toDateString();
            foreach ($rides as $ride) {
                if (! $ride->runsOn($date)) {
                    continue;
                }
                $override = $ride->overrides->first(fn ($o) => $o->date->toDateString() === $date);
                $out->push([
                    'ride' => $ride, 'date' => $date, 'time' => $ride->time,
                    'driver_member_id' => $override ? $override->driver_member_id : $ride->driver_member_id,
                    'overridden' => $override !== null,
                ]);
            }
        }

        return $out->sortBy(fn ($o) => $o['date'].' '.$o['time'])->values();
    }

    /**
     * How many drives each person has done in the $days days *before* $today (today is not counted: it hasn't
     * happened yet). A per-date override counts for whoever it names; rides with no driver count for nobody.
     *
     * @return array<int, int> member id => drives
     */
    public function tally(int $ownerId, CarbonInterface $today, int $days = 56): array
    {
        $counts = [];
        foreach ($this->occurrences($ownerId, $today->copy()->subDays($days), $days) as $o) {
            if ($o['driver_member_id']) {
                $counts[$o['driver_member_id']] = ($counts[$o['driver_member_id']] ?? 0) + 1;
            }
        }

        return $counts;
    }
}
