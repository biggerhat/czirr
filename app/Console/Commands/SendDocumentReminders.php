<?php

namespace App\Console\Commands;

use App\Models\FamilyDocument;
use App\Models\FamilyMember;
use App\Models\User;
use App\Notifications\PushAlert;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** At 9:00 local, warn parents about documents that expire in 60, 30 or 7 days, or today. Each warning is sent once. */
class SendDocumentReminders extends Command
{
    protected $signature = 'documents:remind {--force : Ignore the 9 am check}';

    protected $description = 'Alert people about passports, insurance and other documents that are about to expire';

    /** Days before expiry that trigger a warning (0 = the day itself). */
    public const WARN_AT = [60, 30, 7, 0];

    public function handle(): int
    {
        $sent = 0;

        User::whereNotNull('email_verified_at')->each(function (User $user) use (&$sent) {
            $now = $user->localNow();
            if ((! $this->option('force') && $now->hour !== 9) || ! $user->can('documents.view')) {
                return;
            }

            $ownerId = $user->familyOwnerId();
            $today = $now->copy()->startOfDay();

            /** @var Collection<int, FamilyDocument> $docs */
            $docs = FamilyDocument::where('user_id', $ownerId)->whereNotNull('expires_on')
                ->whereCalendarDay('expires_on', '>=', $today->toDateString())
                ->whereCalendarDay('expires_on', '<=', $today->copy()->addDays(max(self::WARN_AT))->toDateString())
                ->get();

            foreach ($docs as $doc) {
                $days = (int) $today->diffInDays($doc->expires_on->copy()->startOfDay(), false);
                if (! in_array($days, self::WARN_AT, true)) {
                    continue;
                }
                // Keyed by the expiry date, so renewing a document (new date) re-arms its warnings.
                if (! Cache::add("document-reminder:{$user->id}:{$doc->id}:{$doc->expires_on->toDateString()}:{$days}", 1, now()->addDays(2))) {
                    continue;
                }

                $who = $doc->family_member_id ? FamilyMember::find($doc->family_member_id)?->display_name : null;
                $user->notify(new PushAlert(
                    title: $days === 0 ? "{$doc->title} expires today" : "{$doc->title} expires in {$days} days",
                    body: trim(($who ? "{$who} · " : '').'Time to renew it.'),
                    url: '/documents',
                    tag: "document-{$doc->id}",
                ));
                $sent++;
            }
        });

        $this->info("Sent {$sent} document reminder(s).");

        return self::SUCCESS;
    }
}
