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
    /**
     * @param  Collection<int, \App\Models\MediaItem>  $items
     * @param  (callable(\App\Models\MediaItem): string)|null  $folderFor  Folder inside the zip for an item
     * @param  string|null  $manifest  Optional index.csv added to the zip
     */
    public function response(Collection $items, string $name, ?callable $folderFor = null, ?string $manifest = null): StreamedResponse
    {
        $safe = trim(preg_replace('/[^A-Za-z0-9 _-]+/', '', $name) ?: 'gallery');

        return response()->streamDownload(function () use ($items, $folderFor, $manifest) {
            $zip = new ZipStream(
                sendHttpHeaders: false,
                defaultCompressionMethod: CompressionMethod::STORE, // photos/videos are already compressed
                defaultEnableZeroHeader: true,
            );

            $used = [];
            if ($manifest !== null) {
                $zip->addFile('index.csv', $manifest);
            }
            foreach ($items as $item) {
                $stream = $this->storage->disk()->readStream($item->path);
                if (! is_resource($stream)) {
                    continue;
                }
                $folder = $folderFor ? trim(str_replace(['/', '\\'], '_', $folderFor($item))).'/' : '';
                $zip->addFileFromStream($folder.$this->uniqueName($folder.$item->original_name, $used, strlen($folder)), $stream);
                fclose($stream);
            }
            $zip->finish();
        }, $safe.'.zip', ['Content-Type' => 'application/zip']);
    }

    /** @param  array<string, true>  $used */
    private function uniqueName(string $name, array &$used, int $prefix = 0): string
    {
        $dir = substr($name, 0, $prefix);
        $name = str_replace(['/', '\\'], '_', substr($name, $prefix));
        $candidate = $name;
        for ($n = 2; isset($used[strtolower($dir.$candidate)]); $n++) {
            $candidate = pathinfo($name, PATHINFO_FILENAME)." ($n).".pathinfo($name, PATHINFO_EXTENSION);
        }
        $used[strtolower($dir.$candidate)] = true;

        return $candidate;
    }
}
