<?php

namespace App\Console\Commands;

use App\Casts\SealedText;
use App\Models\DocumentAccessLog;
use App\Models\FamilyDocument;
use App\Models\PetDocument;
use App\Support\DocumentVault;
use Illuminate\Console\Command;

/**
 * Brings older documents up to the current protection (idempotent, cheap when there is nothing to do): encrypts
 * files uploaded before encryption existed, seals plain-text notes, and trims the access trail to a year.
 */
class SecureDocuments extends Command
{
    protected $signature = 'documents:secure';

    protected $description = 'Encrypt older family document files and notes, and prune the old access trail';

    public function handle(): int
    {
        $files = $notes = 0;

        FamilyDocument::query()->where(fn ($q) => $q->where('encrypted', false)->whereNotNull('path'))->orWhereNotNull('notes')
            ->each(function (FamilyDocument $doc) use (&$files, &$notes) {
                if (DocumentVault::seal($doc)) {
                    $files++;
                }
                if (! SealedText::isSealed($doc->getRawOriginal('notes'))) {
                    $doc->notes = $doc->notes; // re-assigning runs the cast, which seals it
                    $doc->saveQuietly();
                    $notes++;
                }
            });

        // Vet papers and insurance cards attached to pets get the same treatment.
        PetDocument::where('encrypted', false)->each(function (PetDocument $doc) use (&$files) {
            if (DocumentVault::seal($doc)) {
                $files++;
            }
        });

        $pruned = DocumentAccessLog::where('created_at', '<', now()->subYear())->delete();

        $this->info("Encrypted {$files} file(s) and {$notes} note(s); pruned {$pruned} old log row(s).");

        return self::SUCCESS;
    }
}
