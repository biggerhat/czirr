<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class WeeklyRecap extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array{leaders: list<array{name: string, points: int}>, chores_done: int, bills_paid: int, bills_total: float, meals_next_week: int, goals_reached?: list<array{who: string, goal: string}>, photos_added?: int, ahead?: list<array{day: string, title: string, time: string}>, birthdays?: list<array{name: string, when: string, age: int|null}>, pets?: list<array{name: string, walks: int, minutes: int, due: list<string>}>, quotes?: list<array{who: string, age: string|null, text: string}>, idea?: array{id: int, name: string, best_for: string|null}|null, report?: list<string>, movement?: array{minutes: int, challenge: array{title: string, percent: int, done: bool}|null}|null} $recap */
    public function __construct(public array $recap) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        $channels = [];
        if ($notifiable->notificationPreference('digest_email')) {
            $channels[] = 'mail';
        }
        if ($notifiable->notificationPreference('digest_push') && $notifiable->pushSubscriptions()->exists()) {
            $channels[] = WebPushChannel::class;
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->recap;
        $mail = (new MailMessage)->subject('Your family week in review')->greeting('Happy Sunday, '.$notifiable->name.'!');

        if ($r['leaders']) {
            $mail->line('**Chore leaderboard**');
            foreach ($r['leaders'] as $i => $l) {
                $mail->line(($i + 1).". {$l['name']} — {$l['points']} pts");
            }
        }
        $mail->line("**{$r['chores_done']}** chores completed this week.");
        if ($r['bills_paid']) {
            $mail->line("**{$r['bills_paid']}** bills paid (\$".number_format($r['bills_total'], 2).').');
        }
        foreach ($r['goals_reached'] ?? [] as $g) {
            $mail->line("🎉 **{$g['who']}** reached the savings goal “{$g['goal']}”!");
        }
        if (($r['photos_added'] ?? 0) > 0) {
            $mail->line("**{$r['photos_added']}** new photo".($r['photos_added'] === 1 ? '' : 's').' added to the gallery.');
        }
        if (! empty($r['idea'])) {
            $mail->line("🌳 **Idea for next week:** {$r['idea']['name']}".($r['idea']['best_for'] ? " — {$r['idea']['best_for']}" : ''));
        }
        foreach ($r['quotes'] ?? [] as $q) {
            $mail->line("💬 **{$q['who']}**".($q['age'] ? " ({$q['age']})" : '').": “{$q['text']}”");
        }
        if (! empty($r['movement'])) {
            $m = $r['movement'];
            $line = "👟 **The family moved {$m['minutes']} minutes** this week.";
            if ($m['challenge']) {
                $line .= $m['challenge']['done'] ? " \"{$m['challenge']['title']}\" is done!" : " \"{$m['challenge']['title']}\" is {$m['challenge']['percent']}% of the way there.";
            }
            $mail->line($line);
        }
        if (! empty($r['report'])) {
            $mail->line('**Each person\'s week**');
            foreach ($r['report'] as $line) {
                $mail->line($line);
            }
        }
        foreach ($r['pets'] ?? [] as $p) {
            $bits = [];
            if ($p['walks'] > 0) {
                $bits[] = "{$p['walks']} walk".($p['walks'] === 1 ? '' : 's').($p['minutes'] ? " ({$p['minutes']} min)" : '');
            }
            if ($p['due'] !== []) {
                $bits[] = 'due next week: '.implode(', ', $p['due']);
            }
            $mail->line("🐾 **{$p['name']}** — ".implode(' · ', $bits));
        }
        $mail->line($r['meals_next_week']
            ? "**{$r['meals_next_week']}** meals are planned for next week."
            : 'Nothing is planned for next week yet — a good time to plan meals!');

        if (! empty($r['ahead']) || ! empty($r['birthdays'])) {
            $mail->line('**Coming up next week**');
            foreach ($r['ahead'] ?? [] as $e) {
                $mail->line("{$e['day']} — {$e['title']} ({$e['time']})");
            }
            foreach ($r['birthdays'] ?? [] as $b) {
                $mail->line("🎂 {$b['name']} — {$b['when']}".($b['age'] ? " (turns {$b['age']})" : ''));
            }
        }

        return $mail->action(! empty($r['report']) ? 'Open the report card' : 'Open dashboard', url(! empty($r['report']) ? '/report-card' : '/dashboard'));
    }

    public function toWebPush(object $notifiable, mixed $notification = null): WebPushMessage
    {
        $r = $this->recap;
        $top = $r['leaders'][0] ?? null;

        return (new WebPushMessage)
            ->title('Your family week in review')
            ->icon('/pwa-192x192.png')
            ->body(implode(' · ', array_filter([
                $top ? "{$top['name']} led with {$top['points']} pts" : null,
                "{$r['chores_done']} chores done",
                ! empty($r['goals_reached']) ? count($r['goals_reached']).' savings goal'.(count($r['goals_reached']) === 1 ? '' : 's').' reached' : null,
                ! empty($r['ahead']) ? count($r['ahead']).' things coming up' : null,
                $r['meals_next_week'] ? null : 'plan next week’s meals',
            ])))
            ->tag('weekly-recap')
            ->data(['url' => '/scoreboard']);
    }
}
