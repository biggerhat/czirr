<?php

namespace App\Rules;

use App\Models\MediaItem;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A photo or video of this family that the signed-in user may see. */
class VisibleMediaItem implements ValidationRule
{
    public function __construct(private int $ownerId) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! MediaItem::where('user_id', $this->ownerId)->whereKey($value)->exists()) {
            $fail('That item does not exist.');
        }
    }
}
