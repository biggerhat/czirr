<?php

namespace App\Services;

use App\Models\MediaItem;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipStream\CompressionMethod;
use ZipStream\ZipStream;

/** Streams originals into a zip straight from the gallery disk (nothing is buffered in memory). */
class GalleryZip
{
    public function __construct(private readonly GalleryStorage $storage) {}

    /** @param  Collection<int, MediaItem>  $items */
    public function response(Collection $items, string $name): StreamedResponse
    {
        $safe = trim(preg_replace('/[^A-Za-z0-9 _-]+/', '', $name) ?: 'gallery');

        return response()->streamDownload(function () use ($items) {
            $zip = new ZipStream(
                sendHttpHeaders: false,
                defaultCompressionMethod: CompressionMethod::STORE, // photos/videos are already compressed
                defaultEnableZeroHeader: true,
            );

            $used = [];
            foreach ($items as $item) {
                $stream = $this->storage->disk()->readStream($item->path);
                if (! is_resource($stream)) {
                    continue;
                }
                $zip->addFileFromStream($this->uniqueName($item->original_name, $used), $stream);
                fclose($stream);
            }
            $zip->finish();
        }, $safe.'.zip', ['Content-Type' => 'application/zip']);
    }

    /** @param  array<string, true>  $used */
    private function uniqueName(string $name, array &$used): string
    {
        $name = str_replace(['/', '\\'], '_', $name);
        $candidate = $name;
        for ($n = 2; isset($used[strtolower($candidate)]); $n++) {
            $candidate = pathinfo($name, PATHINFO_FILENAME)." ($n).".pathinfo($name, PATHINFO_EXTENSION);
        }
        $used[strtolower($candidate)] = true;

        return $candidate;
    }
}
