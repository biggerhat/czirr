<?php

namespace App\Console\Commands;

use App\Models\FamilyMember;
use App\Models\Pet;
use App\Models\PetLog;
use App\Models\PetMedication;
use App\Models\PetRecord;
use App\Models\User;
use App\Notifications\PushAlert;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Pet nudges for the grown-ups: medication doses (due, then "still not given?"), mealtimes nobody has logged, and
 * vaccines / check-ups coming due (a week ahead and on the day, 9:00 local). Everything dedupes through Cache::add,
 * and goes quiet the moment someone logs the thing, so two people don't both feed the dog.
 */
class SendPetReminders extends Command
{
    protected $signature = 'pets:remind';

    protected $description = 'Alert about pet medications, meals and vet items that are due';

    private const GRACE = 20;

    public function handle(): int
    {
        $sent = 0;

        Pet::where('is_active', true)->with(['medications.doses', 'records'])->get()->groupBy('user_id')->each(function (Collection $pets, $ownerId) use (&$sent) {
            foreach ($this->recipients((int) $ownerId) as $user) {
                $tz = $user->timezone ?: 'UTC';
                $now = Carbon::now($tz);
                $date = $now->toDateString();

                foreach ($pets as $pet) {
                    $sent += $this->medications($user, $pet, $now, $date, $tz);
                    $sent += $this->meals($user, $pet, $now, $date, $tz);
                    $sent += $this->records($user, $pet, $now, $date);
                }
            }
        });

        $this->info("Sent {$sent} reminder(s).");

        return self::SUCCESS;
    }

    private function medications(User $user, Pet $pet, Carbon $now, string $date, string $tz): int
    {
        $sent = 0;
        foreach ($pet->medications->filter(fn (PetMedication $m) => $m->dueOn($date)) as $med) {
            foreach ($med->times as $time) {
                $stage = $this->stage($now, Carbon::parse("{$date} {$time}", $tz), 30);
                if (! $stage || $med->doses->contains(fn ($d) => $d->scheduled_on->toDateString() === $date && $d->time === $time)) {
                    continue;
                }
                if (! Cache::add("pet-med:{$med->id}:{$date}:{$time}:{$stage}:{$user->id}", 1, now()->addDay())) {
                    continue;
                }
                $user->notify(new PushAlert(
                    title: $stage === 'due' ? "{$pet->name}: {$med->name}" : "Still not given? {$pet->name}: {$med->name}",
                    body: trim(($med->dose ? "{$med->dose} · " : '').'due '.Carbon::parse($time)->format('g:i A')),
                    url: "/pets/{$pet->id}",
                    tag: "pet-med-{$med->id}-{$time}",
                ));
                $sent++;
            }
        }

        return $sent;
    }

    private function meals(User $user, Pet $pet, Carbon $now, string $date, string $tz): int
    {
        $sent = 0;
        foreach ($pet->feeding_times ?? [] as $time) {
            $due = Carbon::parse("{$date} {$time}", $tz);
            $stage = $this->stage($now, $due, 45);
            if (! $stage) {
                continue;
            }
            // Anyone feeding within an hour either side of the scheduled time counts as "fed".
            $fed = PetLog::where('pet_id', $pet->id)->where('kind', 'feeding')
                ->where('logged_at', '>=', $due->copy()->subHour()->utc())->exists();
            if ($fed || ! Cache::add("pet-meal:{$pet->id}:{$date}:{$time}:{$stage}:{$user->id}", 1, now()->addDay())) {
                continue;
            }
            $user->notify(new PushAlert(
                title: $stage === 'due' ? "Time to feed {$pet->name}" : "Has {$pet->name} been fed?",
                body: trim(($pet->food ? "{$pet->food} · " : '').'scheduled '.$due->format('g:i A')),
                url: "/pets/{$pet->id}",
                tag: "pet-meal-{$pet->id}-{$time}",
            ));
            $sent++;
        }

        return $sent;
    }

    private function records(User $user, Pet $pet, Carbon $now, string $date): int
    {
        if ($now->hour !== 9) {
            return 0;
        }
        $sent = 0;
        foreach ($pet->records->filter(fn (PetRecord $r) => $r->next_due_on !== null) as $r) {
            $days = (int) Carbon::parse($date)->diffInDays($r->next_due_on->copy()->startOfDay(), false);
            $stage = match ($days) {
                7 => 'week',
                0 => 'today',
                default => null,
            };
            if (! $stage || ! Cache::add("pet-record:{$r->id}:{$r->next_due_on->toDateString()}:{$stage}:{$user->id}", 1, now()->addDays(2))) {
                continue;
            }
            $user->notify(new PushAlert(
                title: $stage === 'today' ? "{$pet->name}: {$r->title} is due today" : "{$pet->name}: {$r->title} is due in a week",
                body: $pet->vet_name ? "Vet: {$pet->vet_name}".($pet->vet_phone ? " · {$pet->vet_phone}" : '') : 'Time to book it in.',
                url: "/pets/{$pet->id}",
                tag: "pet-record-{$r->id}",
            ));
            $sent++;
        }

        return $sent;
    }

    /** 'due' for the first GRACE minutes after the time, 'late' for GRACE minutes starting $lateAfter minutes after. */
    private function stage(Carbon $now, Carbon $due, int $lateAfter): ?string
    {
        $late = $due->diffInMinutes($now, false); // minutes since due; negative = not yet

        return match (true) {
            $late >= 0 && $late < self::GRACE => 'due',
            $late >= $lateAfter && $late < $lateAfter + self::GRACE => 'late',
            default => null,
        };
    }

    /** @return Collection<int, User> */
    private function recipients(int $ownerId): Collection
    {
        $ids = FamilyMember::where('user_id', $ownerId)->whereNotNull('linked_user_id')->pluck('linked_user_id')->push($ownerId)->unique();

        return User::whereIn('id', $ids)->get()->filter(fn (User $u) => $u->can('pets.create'));
    }
}
