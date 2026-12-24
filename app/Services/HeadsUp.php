<?php

namespace App\Services;

use App\Models\CalendarSubscription;
use App\Models\FamilyDocument;
use App\Models\FamilyList;
use App\Models\FamilyListItem;
use App\Models\GiftIdea;
use App\Models\GoogleCalendarConnection;
use App\Models\HealthRecord;
use App\Models\MaintenanceTask;
use App\Models\Medication;
use App\Models\Pet;
use App\Models\PetLog;
use App\Models\PetMedication;
use App\Models\PetRecord;
use App\Models\SchoolItem;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleRecord;
use Illuminate\Support\Facades\Cache;

/**
 * "Things that need a person" for the dashboard: only what's actionable right now, each
 * item filtered by what the viewer is allowed to see. Empty when all is calm.
 */
class HeadsUp
{
    public function __construct(private RideSchedule $rides, private DailyDigestService $digest) {}

    /** @return list<array{key: string, text: string, href: string, tone: 'danger'|'warn'|'info'}> */
    public function for(User $user): array
    {
        $ownerId = $user->familyOwnerId();
        $now = $user->localNow();
        $today = $now->copy()->startOfDay();
        $me = $user->myFamilyMember();
        $items = [];

        if ($user->can('growth.view')) {
            $waiting = 0;
            $date = $today->toDateString();
            Medication::where('user_id', $ownerId)->where('is_active', true)->with('doses')->get()->each(function (Medication $m) use (&$waiting, $date, $now) {
                if (! $m->dueOn($date)) {
                    return;
                }
                foreach ($m->times as $t) {
                    $given = $m->doses->contains(fn ($d) => $d->scheduled_on->toDateString() === $date && $d->time === $t);
                    if (! $given && $t <= $now->format('H:i')) {
                        $waiting++;
                    }
                }
            });
            if ($waiting > 0) {
                $items[] = ['key' => 'meds', 'text' => $waiting === 1 ? '1 medication dose is waiting to be given' : "{$waiting} medication doses are waiting to be given", 'href' => '/health', 'tone' => 'warn'];
            }
        }

        if ($user->can('pets.view')) {
            $date = $today->toDateString();
            $pets = Pet::where('user_id', $ownerId)->where('is_active', true)->get();
            $names = fn ($ids) => $pets->whereIn('id', $ids)->pluck('name')->unique()->take(3)->implode(', ');

            $overdue = PetRecord::where('user_id', $ownerId)->whereIn('pet_id', $pets->pluck('id'))->whereCalendarDay('next_due_on', '<', $date)->get()
                ->filter(fn (PetRecord $r) => ! PetRecord::where('pet_id', $r->pet_id)->where('title', $r->title)->where('occurred_on', '>', $r->occurred_on)->exists());
            if ($overdue->isNotEmpty()) {
                $items[] = ['key' => 'pet-overdue', 'text' => $overdue->count() === 1 ? "{$overdue->first()->title} is overdue for {$names($overdue->pluck('pet_id'))}" : "{$overdue->count()} pet vet items are overdue ({$names($overdue->pluck('pet_id'))})", 'href' => '/pets', 'tone' => 'danger'];
            }

            $waiting = collect();
            PetMedication::where('user_id', $ownerId)->where('is_active', true)->with('doses')->get()->each(function (PetMedication $m) use (&$waiting, $date, $now) {
                foreach ($m->dueOn($date) ? $m->times : [] as $t) {
                    if ($t <= $now->format('H:i') && ! $m->doses->contains(fn ($d) => $d->scheduled_on->toDateString() === $date && $d->time === $t)) {
                        $waiting->push($m->pet_id);
                    }
                }
            });
            if ($waiting->isNotEmpty()) {
                $items[] = ['key' => 'pet-meds', 'text' => "{$waiting->count()} pet medication ".($waiting->count() === 1 ? 'dose is' : 'doses are')." waiting ({$names($waiting)})", 'href' => '/pets', 'tone' => 'warn'];
            }

            // A pet with scheduled meals that has had none logged by the time its last meal was due.
            $unfed = $pets->filter(function (Pet $p) use ($now, $today) {
                $due = collect($p->feeding_times ?? [])->filter(fn ($t) => $t <= $now->copy()->subMinutes(45)->format('H:i') && $now->copy()->subMinutes(45)->isSameDay($now));
                if ($due->isEmpty()) {
                    return false;
                }
                $meals = PetLog::where('pet_id', $p->id)->where('kind', 'feeding')->where('logged_at', '>=', $today->copy()->utc())->count();

                return $meals < $due->count();
            });
            if ($unfed->isNotEmpty()) {
                $items[] = ['key' => 'pet-fed', 'text' => 'Has '.$unfed->pluck('name')->take(3)->implode(', ').' been fed?', 'href' => '/pets', 'tone' => 'warn'];
            }
        }

        if ($user->can('school.view')) {
            $date = $today->toDateString();
            $open = SchoolItem::where('user_id', $ownerId)->whereNull('done_at')->whereNotNull('due_on')
                ->whereCalendarDay('due_on', '<=', $today->copy()->addDay()->toDateString())->get();
            $late = $open->filter(fn (SchoolItem $i) => $i->due_on->toDateString() < $date);
            $soon = $open->reject(fn (SchoolItem $i) => $i->due_on->toDateString() < $date);
            if ($late->isNotEmpty()) {
                $items[] = ['key' => 'school-late', 'text' => $late->count() === 1 ? "{$late->first()->title} is past due" : "{$late->count()} school items are past due", 'href' => '/school', 'tone' => 'danger'];
            }
            if ($soon->isNotEmpty()) {
                $items[] = ['key' => 'school-soon', 'text' => $soon->count() === 1 ? "{$soon->first()->title} is due ".($soon->first()->due_on->toDateString() === $date ? 'today' : 'tomorrow') : "{$soon->count()} school items are due today or tomorrow", 'href' => '/school', 'tone' => 'warn'];
            }
        }

        if ($user->can('school.edit')) {
            $pts = app(\App\Services\SchoolPointsService::class);
            $rates = $pts->rates($ownerId);
            $cut = now()->subDays((int) config('school.approve_within_days', 14))->startOfDay(); // same window as SchoolPointsService::recent
            $doneItems = SchoolItem::where('user_id', $ownerId)->whereNotNull('done_at')->where('done_at', '>=', $cut)
                ->whereNotIn('id', \App\Models\SchoolPoint::where('user_id', $ownerId)->whereNotNull('school_item_id')->select('school_item_id'))->get()
                ->filter(fn (SchoolItem $i) => $pts->itemWorth($i, $rates) > 0)->count();
            $logs = \App\Models\ReadingLog::where('user_id', $ownerId)->whereCalendarDay('read_on', '>=', $cut->toDateString())
                ->whereNotIn('id', \App\Models\SchoolPoint::where('user_id', $ownerId)->whereNotNull('reading_log_id')->select('reading_log_id'))->get()
                ->filter(fn (\App\Models\ReadingLog $l) => $pts->logWorth($l, $rates) > 0)->count();
            if ($doneItems + $logs > 0) {
                $n = $doneItems + $logs;
                $items[] = ['key' => 'school-approve', 'text' => $n === 1 ? '1 finished school item is waiting for your approval' : "{$n} finished school items are waiting for your approval", 'href' => '/school', 'tone' => 'info'];
            }
        }

        if ($user->can('vehicles.view')) {
            $date = $today->toDateString();
            $soonDate = $today->copy()->addDays(14)->toDateString();
            $vehicles = Vehicle::where('user_id', $ownerId)->where('is_active', true)->with('records')->get();
            $due = collect();
            foreach ($vehicles as $v) {
                foreach ($v->records->whereNotNull('next_due_on') as $r) {
                    /** @var VehicleRecord $r */
                    if ($r->next_due_on !== null && $r->next_due_on->toDateString() <= $soonDate
                        && ! $v->records->contains(fn (VehicleRecord $n) => $n->title === $r->title && $n->occurred_on->gt($r->occurred_on))) {
                        $due->push(['title' => $r->title, 'vehicle' => $v->name, 'late' => $r->next_due_on->toDateString() < $date]);
                    }
                }
            }
            $late = $due->where('late', true);
            if ($late->isNotEmpty()) {
                $items[] = ['key' => 'vehicle-late', 'text' => $late->count() === 1 ? "{$late->first()['title']} is overdue on {$late->first()['vehicle']}" : "{$late->count()} vehicle jobs are overdue", 'href' => '/vehicles', 'tone' => 'danger'];
            }
            $soonRows = $due->where('late', false);
            if ($soonRows->isNotEmpty()) {
                $items[] = ['key' => 'vehicle-soon', 'text' => $soonRows->count() === 1 ? "{$soonRows->first()['title']} is due soon on {$soonRows->first()['vehicle']}" : "{$soonRows->count()} vehicle jobs are due in the next two weeks", 'href' => '/vehicles', 'tone' => 'warn'];
            }
        }

        if ($user->can('growth.edit')) {
            $date = $today->toDateString();
            $soonDate = $today->copy()->addDays(14)->toDateString();
            $due = HealthRecord::openDue(HealthRecord::with('member:id,name,nickname')->where('user_id', $ownerId)->whereNotNull('next_due_on')->get())
                ->filter(fn (HealthRecord $r) => $r->next_due_on !== null && $r->next_due_on->toDateString() <= $soonDate);
            $late = $due->filter(fn (HealthRecord $r) => $r->next_due_on !== null && $r->next_due_on->toDateString() < $date);
            $soon = $due->diff($late);
            if ($late->isNotEmpty()) {
                $f = $late->first();
                $items[] = ['key' => 'health-late', 'text' => $late->count() === 1 ? "{$f->title} is overdue for {$f->member->display_name}" : "{$late->count()} check-ups or vaccines are overdue", 'href' => '/health-records', 'tone' => 'danger'];
            }
            if ($soon->isNotEmpty()) {
                $f = $soon->first();
                $items[] = ['key' => 'health-soon', 'text' => $soon->count() === 1 ? "{$f->title} for {$f->member->display_name} is due soon" : "{$soon->count()} check-ups or vaccines are due in the next two weeks", 'href' => '/health-records', 'tone' => 'warn'];
            }
        }

        if ($user->can('gifts.view')) {
            $unbought = GiftIdea::with('member:id,name,nickname')->where('user_id', $ownerId)->where('status', 'idea')->whereNotNull('occasion_on')
                ->whereCalendarDay('occasion_on', '>=', $today->toDateString())
                ->whereCalendarDay('occasion_on', '<=', $today->copy()->addDays(14)->toDateString())->orderBy('occasion_on')->get();
            if ($unbought->isNotEmpty()) {
                $first = $unbought->first();
                $days = (int) $today->diffInDays($first->occasion_on);
                $who = $first->family_member_id ? $first->member->display_name : $first->recipient_name;
                $items[] = ['key' => 'gift-soon', 'text' => $unbought->count() === 1
                    ? "A gift for {$who} isn't bought yet (".($days === 0 ? 'today' : "in {$days} day".($days === 1 ? '' : 's')).')'
                    : "{$unbought->count()} gifts aren't bought yet (next: {$who} in {$days} days)", 'href' => '/gifts', 'tone' => 'warn'];
            }
        }

        if ($user->can('chores.view')) {
            $tasks = MaintenanceTask::where('user_id', $ownerId)->get();
            $overdue = $tasks->filter(fn ($t) => $t->next_due_on->toDateString() < $today->toDateString());
            $soon = $tasks->filter(fn ($t) => $t->next_due_on->toDateString() >= $today->toDateString() && $t->next_due_on->toDateString() <= $today->copy()->addDays(7)->toDateString());
            if ($overdue->isNotEmpty()) {
                $items[] = ['key' => 'maint-overdue', 'text' => $overdue->count() === 1 ? "{$overdue->first()->name} is overdue" : "{$overdue->count()} maintenance tasks are overdue", 'href' => '/maintenance', 'tone' => 'danger'];
            }
            if ($soon->isNotEmpty()) {
                $items[] = ['key' => 'maint-soon', 'text' => $soon->count() === 1 ? "{$soon->first()->name} is due this week" : "{$soon->count()} maintenance tasks are due this week", 'href' => '/maintenance', 'tone' => 'info'];
            }
        }

        if ($user->can('events.view')) {
            foreach ($this->rides->occurrences($ownerId, $today, 1) as $o) {
                $time = \Carbon\Carbon::parse($o['time'])->format('g:i A');
                if ($o['driver_member_id'] === null) {
                    $items[] = ['key' => "ride-{$o['ride']->id}", 'text' => "Nobody is driving {$o['ride']->title} at {$time}", 'href' => '/rides', 'tone' => 'danger'];
                } elseif ($me && $o['driver_member_id'] === $me->id) {
                    $items[] = ['key' => "ride-{$o['ride']->id}", 'text' => "You're driving {$o['ride']->title} at {$time}", 'href' => '/rides', 'tone' => 'info'];
                }
            }
            foreach ($this->digest->build($user, $now)['birthdays'] as $i => $b) {
                $items[] = ['key' => "bday-{$i}", 'text' => "{$b['name']}'s birthday is {$b['when']}".($b['age'] ? " (turns {$b['age']})" : ''), 'href' => '/calendar', 'tone' => 'info'];
            }
        }

        if ($me && $user->can('lists.view')) {
            $visible = FamilyList::visibleTo($user)->pluck('id');
            $due = FamilyListItem::where('assigned_member_id', $me->id)->whereIn('family_list_id', $visible)
                ->where('is_completed', false)->whereCalendarDay('due_on', '<=', $today->toDateString())->orderBy('due_on')->get();
            if ($due->isNotEmpty()) {
                $items[] = ['key' => 'tasks', 'text' => $due->count() === 1 ? "Your task is due: {$due->first()->name}" : "{$due->count()} of your tasks are due", 'href' => '/lists/'.$due->first()->family_list_id, 'tone' => 'warn'];
            }
        }

        // Family papers: expired is urgent, expiring within a month is a nudge (documents:remind also warns).
        if ($user->can('documents.view')) {
            $date = $today->toDateString();
            $expired = FamilyDocument::where('user_id', $ownerId)->whereNotNull('expires_on')->whereCalendarDay('expires_on', '<', $date)->count();
            $soon = FamilyDocument::where('user_id', $ownerId)->whereCalendarDay('expires_on', '>=', $date)
                ->whereCalendarDay('expires_on', '<=', $today->copy()->addDays(30)->toDateString())->count();
            if ($expired > 0) {
                $items[] = ['key' => 'docs-expired', 'text' => $expired === 1 ? '1 family document has expired' : "{$expired} family documents have expired", 'href' => '/documents', 'tone' => 'danger'];
            }
            if ($soon > 0) {
                $items[] = ['key' => 'docs-soon', 'text' => $soon === 1 ? '1 family document expires within a month' : "{$soon} family documents expire within a month", 'href' => '/documents', 'tone' => 'warn'];
            }
        }

        // Severe weather for the family's area (read from the cache the scheduler fills; never calls out here).
        foreach (app(WeatherAlerts::class)->cached($user->familyOwner()) as $i => $w) {
            $items[] = ['key' => "weather-{$i}", 'text' => $w['headline'], 'href' => '/dashboard', 'tone' => $w['severity'] === 'Extreme' ? 'danger' : 'warn'];
        }

        // Outside calendars that quietly stopped working.
        if ($user->can('events.edit')) {
            $broken = CalendarSubscription::where('user_id', $ownerId)->whereNotNull('last_error')->count();
            if ($broken > 0) {
                $items[] = ['key' => 'subs-error', 'text' => $broken === 1 ? 'A subscribed calendar could not be read' : "{$broken} subscribed calendars could not be read", 'href' => '/calendar/subscriptions', 'tone' => 'warn'];
            }
        }
        if ($user->can('family.edit') && GoogleCalendarConnection::where('user_id', $ownerId)->whereNotNull('last_error')->exists()) {
            $items[] = ['key' => 'google-error', 'text' => 'Google Calendar sync needs attention', 'href' => '/calendar/google', 'tone' => 'warn'];
        }

        // Admins: the scheduler sends every reminder, so a stopped one is worth shouting about. (No heartbeat at all is left to System health.)
        if ($user->can('roles.manage') && ($beat = Cache::get('scheduler:heartbeat')) && now()->timestamp - (int) $beat > 15 * 60) {
            $items[] = ['key' => 'scheduler', 'text' => 'Reminders may not be sending: the scheduler has not checked in for a while', 'href' => '/admin/health', 'tone' => 'danger'];
        }

        return $items;
    }
}
