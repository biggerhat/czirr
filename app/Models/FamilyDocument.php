<?php

namespace App\Models;

use App\Support\PrivatePhoto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something worth keeping where the whole household can find it: passport, insurance card, vaccination record…
 * The file (optional) is private on the gallery disk; `expires_on` drives the renewal reminders.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $family_member_id
 * @property string $title
 * @property string $category
 * @property \Illuminate\Support\Carbon|null $expires_on
 * @property string|null $notes
 * @property string|null $path
 */
class FamilyDocument extends Model
{
    public const CATEGORIES = ['identity', 'insurance', 'medical', 'school', 'travel', 'vehicle', 'home', 'other'];

    protected $fillable = ['title', 'category', 'family_member_id', 'expires_on', 'notes'];

    /** The storage path never leaves the server. */
    protected $hidden = ['path'];

    protected $appends = ['has_file'];

    protected function casts(): array
    {
        return ['expires_on' => 'date:Y-m-d'];
    }

    protected static function booted(): void
    {
        // The DB cascade skips model events, so User/Member deletion paths must also call delete() per row.
        static::deleting(fn (self $d) => PrivatePhoto::delete($d->path));
    }

    public function getHasFileAttribute(): bool
    {
        return $this->path !== null;
    }

    /** @return BelongsTo<FamilyMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class, 'family_member_id');
    }
}
