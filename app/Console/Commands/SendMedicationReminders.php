<?php

namespace App\Console\Commands;

use App\Models\FamilyMember;
use App\Models\Medication;
use App\Models\User;
use App\Notifications\PushAlert;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Nudges the grown-ups when a scheduled dose comes due, and once more 30 minutes later if
 * nobody has marked it given. Silent once it's logged, so two parents don't double-dose.
 */
class SendMedicationReminders extends Command
{
    protected $signature = 'medications:remind';

    protected $description = 'Alert about medication doses that are due and not yet logged';

    private const GRACE = 20;

    public function handle(): int
    {
        $sent = 0;

        Medication::where('is_active', true)->with(['familyMember', 'doses'])->get()->groupBy('user_id')->each(function ($meds, $ownerId) use (&$sent) {
            $recipients = $this->recipients((int) $ownerId);

            foreach ($recipients as $user) {
                $now = Carbon::now($user->timezone ?: 'UTC');
                $date = $now->toDateString();

                foreach ($meds as $med) {
                    if (! $med->dueOn($date)) {
                        continue;
                    }
                    foreach ($med->times as $time) {
                        $due = Carbon::parse("{$date} {$time}", $user->timezone ?: 'UTC');
                        $late = $now->diffInMinutes($due, false) * -1; // minutes since due (negative = not yet)
                        $stage = match (true) {
                            $late >= 0 && $late < self::GRACE => 'due',
                            $late >= 30 && $late < 30 + self::GRACE => 'late',
                            default => null,
                        };
                        if (! $stage || $med->doses->contains(fn (\App\Models\MedicationDose $d) => $d->scheduled_on->toDateString() === $date && $d->time === $time)) {
                            continue;
                        }
                        if (! Cache::add("med-remind:{$med->id}:{$date}:{$time}:{$stage}:{$user->id}", 1, now()->addDay())) {
                            continue;
                        }

                        $who = $med->familyMember->display_name;
                        $user->notify(new PushAlert(
                            title: $stage === 'due' ? "{$who}: {$med->name}" : "Still not given? {$who}: {$med->name}",
                            body: trim(($med->dose ? "{$med->dose} · " : '')."due {$due->format('g:i A')}"),
                            url: '/health',
                            tag: "med-{$med->id}-{$time}",
                            actions: $user->can('growth.create') ? ['given' => [
                                'title' => 'Mark given',
                                'url' => \Illuminate\Support\Facades\URL::temporarySignedRoute('push-action.dose', now()->addHours(3), ['id' => $med->id, 'user' => $user->id, 'time' => $time]),
                            ]] : [],
                        ));
                        $sent++;
                    }
                }
            }
        });

        $this->info("Sent {$sent} reminder(s).");

        return self::SUCCESS;
    }

    /** @return \Illuminate\Support\Collection<int, User> People in the family who can give doses. */
    private function recipients(int $ownerId)
    {
        $ids = FamilyMember::where('user_id', $ownerId)->whereNotNull('linked_user_id')->pluck('linked_user_id')->push($ownerId)->unique();

        return User::whereIn('id', $ids)->get()->filter(fn (User $u) => $u->can('growth.create'));
    }
}
