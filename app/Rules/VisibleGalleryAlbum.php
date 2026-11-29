<?php

namespace App\Rules;

use App\Models\GalleryAlbum;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** An album of this family that the signed-in user may see (private albums count as missing). */
class VisibleGalleryAlbum implements ValidationRule
{
    public function __construct(private int $ownerId) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! GalleryAlbum::where('user_id', $this->ownerId)->whereKey($value)->exists()) {
            $fail('That album does not exist.');
        }
    }
}
