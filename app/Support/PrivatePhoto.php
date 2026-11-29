<?php

namespace App\Support;

use App\Services\GalleryStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Small private image attachments (chore proof, receipts): stored on the gallery disk,
 * never publicly addressable, streamed back through an authorised route.
 */
class PrivatePhoto
{
    public const RULES = ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif', 'max:8192'];

    public static function store(UploadedFile $file, string $dir): string
    {
        $path = $file->storeAs($dir, Str::uuid().'.'.$file->extension(), config('gallery.disk'));
        if (! $path) {
            abort(500, 'Could not store the photo.');
        }

        return $path;
    }

    public static function delete(?string $path): void
    {
        if ($path) {
            app(GalleryStorage::class)->disk()->delete($path);
        }
    }

    public static function response(?string $path): StreamedResponse
    {
        if (! $path) {
            abort(404);
        }

        return app(GalleryStorage::class)->disk()->response($path, null, [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
