<?php

namespace App\Services;

use App\Models\MediaItem;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Talks to the gallery disk. On Backblaze B2 (S3 driver) the browser uploads straight to the
 * bucket through a presigned PUT and views files through presigned GETs, so big videos never
 * pass through PHP. On any other driver (local dev / tests) the same protocol is served by
 * the app itself through signed routes.
 */
class GalleryStorage
{
    public function disk(): Filesystem
    {
        return Storage::disk(config('gallery.disk'));
    }

    public function isRemote(): bool
    {
        return config('filesystems.disks.'.config('gallery.disk').'.driver') === 's3';
    }

    public function newPath(int $ownerId, string $extension): string
    {
        return sprintf('gallery/%d/%s/%s.%s', $ownerId, now()->format('Y/m'), Str::ulid(), strtolower($extension));
    }

    public function thumbPath(string $originalPath): string
    {
        return preg_replace('#^gallery/(\d+)/.*/([^/]+)\.[^.]+$#', 'gallery/$1/thumbs/$2.jpg', $originalPath);
    }

    /** @return array{method: string, url: string, headers: array<string, string>} */
    public function uploadTarget(MediaItem $item, string $kind): array
    {
        $path = $kind === 'thumb' ? $item->thumb_path : $item->path;
        $mime = $kind === 'thumb' ? 'image/jpeg' : $item->mime;

        if ($this->isRemote()) {
            /** @var \Illuminate\Filesystem\AwsS3V3Adapter $disk */
            $disk = $this->disk();
            $target = $disk->temporaryUploadUrl($path, now()->addHours(2), ['ContentType' => $mime]);

            return ['method' => 'PUT', 'url' => $target['url'], 'headers' => $target['headers']];
        }

        return [
            'method' => 'PUT',
            'url' => URL::temporarySignedRoute('gallery.upload', now()->addHours(2), ['mediaItem' => $item->id, 'kind' => $kind]),
            'headers' => ['Content-Type' => $mime],
        ];
    }

    /** Signed view URL. Stable within the hour so browsers can cache thumbnails. */
    public function url(MediaItem $item, string $kind = 'original', bool $download = false, ?int $shareId = null): ?string
    {
        $path = $kind === 'thumb' ? $item->thumb_path : $item->path;
        if (! $path) {
            return null;
        }
        $expires = now()->startOfHour()->addHours((int) config('gallery.url_hours'));

        if ($this->isRemote()) {
            $options = $download
                ? ['ResponseContentDisposition' => 'attachment; filename="'.addslashes($item->original_name).'"']
                : [];

            return $this->disk()->temporaryUrl($path, $expires, $options);
        }

        if ($shareId) {
            return URL::temporarySignedRoute('gallery.shared.file', $expires, ['share' => $shareId, 'mediaItem' => $item->id, 'kind' => $kind, 'download' => $download ? 1 : null]);
        }

        return URL::temporarySignedRoute('gallery.file', $expires, ['mediaItem' => $item->id, 'kind' => $kind, 'download' => $download ? 1 : null]);
    }

    public function exists(string $path): bool
    {
        return $this->disk()->exists($path);
    }

    public function delete(MediaItem $item): void
    {
        $this->disk()->delete(array_filter([$item->path, $item->thumb_path]));
    }

    /** Remove every file belonging to a family (account deletion). */
    public function purge(int $ownerId): void
    {
        $this->disk()->deleteDirectory('gallery/'.$ownerId);
    }
}
