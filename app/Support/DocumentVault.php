<?php

namespace App\Support;

use App\Models\FamilyDocument;
use App\Models\PetDocument;
use App\Services\GalleryStorage;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Family document files are encrypted with the app key before they reach the disk, so a copy of the bucket (or a
 * leaked backup of it) is unreadable without APP_KEY. Files are opened only through an authorised route, which
 * decrypts them on the way out. Uploads from before this existed stay readable and are converted by `documents:secure`.
 */
class DocumentVault
{
    private const SERVE_MIMES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

    private static function disk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return app(GalleryStorage::class)->disk();
    }

    /** Encrypts and stores an upload; returns the storage path. */
    public static function store(UploadedFile $file, string $dir): string
    {
        $path = $dir.'/'.Str::uuid().'.enc';
        if (! self::disk()->put($path, Crypt::encryptString((string) file_get_contents($file->getRealPath())))) {
            abort(500, 'Could not store the document.');
        }

        return $path;
    }

    public static function response(FamilyDocument|PetDocument $doc): Response|StreamedResponse
    {
        if (! $doc->path) {
            abort(404);
        }
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];

        if (! $doc->encrypted) {
            return self::disk()->response($doc->path, null, $headers); // not yet converted
        }

        $raw = self::disk()->get($doc->path);
        if ($raw === null) {
            abort(404);
        }
        try {
            $plain = Crypt::decryptString($raw);
        } catch (DecryptException) {
            abort(500, 'This file can no longer be read (was the app key changed?).');
        }

        $mime = in_array($doc->mime, self::SERVE_MIMES, true) ? $doc->mime : 'application/octet-stream';
        $name = preg_replace('/[^A-Za-z0-9._ -]/', '_', (string) ($doc->original_name ?: 'document')) ?: 'document';

        return response($plain, 200, $headers + ['Content-Type' => $mime, 'Content-Disposition' => 'inline; filename="'.$name.'"']);
    }

    /** Converts one legacy (plain) file to an encrypted one in place. Returns false if there was nothing to do. */
    public static function seal(FamilyDocument|PetDocument $doc): bool
    {
        if (! $doc->path || $doc->encrypted) {
            return false;
        }
        $disk = self::disk();
        $plain = $disk->get($doc->path);
        if ($plain === null) {
            return false; // the file is already gone; leave the row alone
        }

        $new = ($doc instanceof PetDocument ? 'pet-documents/' : 'documents/').$doc->user_id.'/'.Str::uuid().'.enc';
        $disk->put($new, Crypt::encryptString($plain));
        $old = $doc->path;
        $doc->forceFill(['path' => $new, 'encrypted' => true])->saveQuietly();
        $disk->delete($old);

        return true;
    }
}
