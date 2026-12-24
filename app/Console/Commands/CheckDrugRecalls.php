<?php

namespace App\Console\Commands;

use App\Models\FamilyMember;
use App\Models\Medication;
use App\Models\User;
use App\Notifications\PushAlert;
use App\Services\DrugLookup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Mondays at 9:00 local, look up each active medication's name in the FDA's recent drug recalls and alert the
 * family's parents once per recall. Only drug names are sent. The alert says a recall exists for products
 * with that name: a recall is usually for particular lots, so it tells people to check the package, never that
 * theirs is affected. A failing lookup skips that drug until next week.
 */
class CheckDrugRecalls extends Command
{
    protected $signature = 'medications:recalls {--force : Ignore the Monday 9 am check}';

    protected $description = 'Check active medications for recent FDA drug recalls';

    public function handle(DrugLookup $lookup): int
    {
        $sent = 0;

        $ownerIds = Medication::where('is_active', true)->distinct()->pluck('user_id');
        User::whereIn('id', $ownerIds)->each(function (User $owner) use ($lookup, &$sent) {
            $now = $owner->localNow();
            if (! $this->option('force') && ($now->dayOfWeekIso !== 1 || $now->hour !== 9)) {
                return;
            }
            $parents = User::whereIn('id', FamilyMember::where('user_id', $owner->id)->whereNotNull('linked_user_id')->pluck('linked_user_id'))
                ->get()->push($owner)->unique('id')->filter(fn (User $u) => $u->can('growth.edit'));

            $names = Medication::where('user_id', $owner->id)->where('is_active', true)->pluck('name')
                ->map(fn ($n) => trim((string) $n))->filter()->unique(fn ($n) => mb_strtolower($n));

            foreach ($names as $name) {
                try {
                    $recalls = $lookup->recalls($name);
                } catch (RuntimeException) {
                    continue;
                }
                // Cache::add is the once-per-recall guard (a year is longer than the 90-day window we look back).
                $new = collect($recalls)->filter(fn ($r) => Cache::add("drugrecall:{$owner->id}:{$r['id']}", 1, now()->addYear()));
                if ($new->isEmpty()) {
                    continue;
                }
                foreach ($parents as $parent) {
                    $parent->notify(new PushAlert(
                        title: "FDA recall mentions {$name}",
                        body: ($new->first()['reason'] ?: 'See the FDA recall list.').' Check the package against the notice before the next dose.',
                        url: '/health',
                        tag: 'drug-recall-'.md5($name),
                    ));
                    $sent++;
                }
            }
        });

        $this->info("Sent {$sent} drug recall alert(s).");

        return self::SUCCESS;
    }
}
