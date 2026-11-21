<?php

namespace App\Console\Commands;

use App\Models\MediaItem;
use App\Services\GalleryStorage;
use Illuminate\Console\Command;

class PruneGalleryUploads extends Command
{
    protected $signature = 'gallery:prune-pending';

    protected $description = 'Delete gallery uploads that never finished (and any partial files) after a day';

    public function handle(GalleryStorage $storage): int
    {
        $count = 0;
        MediaItem::where('status', 'pending')->where('created_at', '<', now()->subDay())
            ->each(function (MediaItem $item) use ($storage, &$count) {
                $storage->delete($item);
                $item->delete();
                $count++;
            });

        $this->info("Pruned {$count} unfinished upload(s).");

        return self::SUCCESS;
    }
}
