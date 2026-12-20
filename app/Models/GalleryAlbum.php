<?php

namespace App\Models;

use App\Models\Scopes\GalleryVisibility;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string|null $description
 * @property int|null $cover_item_id
 * @property int $sort_order
 * @property bool $restricted
 * @property int|null $created_by
 */
#[ScopedBy([GalleryVisibility::class])]
class GalleryAlbum extends Model
{
    /** Other families get a 404, not a 403 (see EnsureOwnsRouteModels). */
    public const NOT_FOUND_ACROSS_FAMILIES = true;

    protected $fillable = ['name', 'description', 'cover_item_id', 'sort_order'];

    protected function casts(): array
    {
        return ['restricted' => 'boolean'];
    }

    /**
     * Family members allowed in when the album is restricted.
     *
     * @return BelongsToMany<FamilyMember, $this>
     */
    public function visibleMembers(): BelongsToMany
    {
        return $this->belongsToMany(FamilyMember::class, 'gallery_album_member');
    }

    /** @return HasMany<MediaItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(MediaItem::class, 'album_id');
    }

    /** Only the family owner or whoever made the album decides who can see it. */
    public function canBeManagedBy(User $user): bool
    {
        return $this->user_id === $user->id || $this->created_by === $user->id;
    }
}
