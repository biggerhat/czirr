<?php

namespace App\Console\Commands;

use App\Models\FamilyMember;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\PushAlert;
use App\Services\VehicleLookup;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Mondays at 9:00 local, ask NHTSA about each active vehicle's make/model/year and alert parents once per new recall.
 * A failing lookup skips that vehicle (it is retried next week) and never stops the rest.
 */
class CheckVehicleRecalls extends Command
{
    protected $signature = 'vehicles:recalls {--force : Ignore the Monday 9 am check}';

    protected $description = 'Check vehicles for new NHTSA safety recalls';

    public function handle(VehicleLookup $lookup): int
    {
        $sent = 0;

        // One pass per family (its owner), at the owner's local Monday 9 am; every parent is then alerted.
        $ownerIds = Vehicle::where('is_active', true)->distinct()->pluck('user_id');
        User::whereIn('id', $ownerIds)->each(function (User $owner) use ($lookup, &$sent) {
            $now = $owner->localNow();
            if (! $this->option('force') && ($now->dayOfWeekIso !== 1 || $now->hour !== 9)) {
                return;
            }
            $parents = User::whereIn('id', FamilyMember::where('user_id', $owner->id)->whereNotNull('linked_user_id')->pluck('linked_user_id'))
                ->get()->push($owner)->unique('id')->filter(fn (User $u) => $u->can('vehicles.view'));

            foreach (Vehicle::where('user_id', $owner->id)->where('is_active', true)->get() as $v) {
                if (! $v->make || ! $v->model || ! $v->year) {
                    continue;
                }
                try {
                    $recalls = $lookup->recalls($v->make, $v->model, $v->year);
                } catch (RuntimeException) {
                    continue; // retried next week
                }
                $seen = collect($v->recalls_seen ?? []);
                $unseen = collect($recalls)->reject(fn ($r) => $seen->contains($r['id']));
                // First look at a vehicle: NHTSA lists every campaign ever filed for the model year (a 2003 Accord has
                // 24), so only recalls from the past year alert; the rest are recorded quietly and stay on the page.
                $first = $v->recalls_checked_at === null;
                $cutoff = now()->subYear()->toDateString();
                $new = $first ? $unseen->filter(fn ($r) => ($r['date'] ?? '') >= $cutoff) : $unseen;

                if ($new->isNotEmpty()) {
                    $lead = $new->first();
                    foreach ($parents as $parent) {
                        $parent->notify(new PushAlert(
                            title: $new->count() === 1 ? "Safety recall for {$v->name}" : "{$new->count()} safety recalls for {$v->name}",
                            body: $lead['component'] ?: ($lead['summary'] ?? 'See the Vehicles page for details.'),
                            url: '/vehicles',
                            tag: "recall-{$v->id}",
                        ));
                        $sent++;
                    }
                }
                if ($unseen->isNotEmpty()) {
                    $v->forceFill(['recalls_seen' => $seen->merge($unseen->pluck('id'))->unique()->values()->all()]);
                }
                $v->forceFill(['recalls_checked_at' => now()])->save();
            }
        });

        $this->info("Sent {$sent} recall alert(s).");

        return self::SUCCESS;
    }
}
