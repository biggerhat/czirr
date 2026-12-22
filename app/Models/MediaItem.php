<?php

namespace App\Models;

use App\Models\Scopes\GalleryVisibility;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A photo or video in the family gallery. Files live on the gallery disk (Backblaze B2);
 * this row is the metadata. `pending` rows are uploads that haven't been confirmed yet.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $uploaded_by
 * @property int|null $album_id
 * @property string $type
 * @property string $path
 * @property string|null $thumb_path
 * @property string $original_name
 * @property string $mime
 * @property int $size
 * @property int|null $width
 * @property int|null $height
 * @property int|null $duration
 * @property \Carbon\CarbonInterface|null $taken_at
 * @property string|null $caption
 * @property bool $is_favorite
 * @property int $sort_order
 * @property string $status
 * @property numeric-string|null $latitude
 * @property numeric-string|null $longitude
 * @property string|null $fingerprint
 * @property int|null $event_id
 * @property int|null $recipe_id
 */
#[ScopedBy([GalleryVisibility::class])]
class MediaItem extends Model
{
    /** Other families get a 404, not a 403 (see EnsureOwnsRouteModels). */
    public const NOT_FOUND_ACROSS_FAMILIES = true;

    protected $fillable = [
        'uploaded_by', 'album_id', 'type', 'path', 'thumb_path', 'original_name', 'mime', 'size',
        'width', 'height', 'duration', 'taken_at', 'caption', 'is_favorite', 'sort_order', 'status',
        'latitude', 'longitude', 'fingerprint', 'event_id', 'recipe_id',
    ];

    protected function casts(): array
    {
        return ['taken_at' => 'datetime', 'is_favorite' => 'boolean', 'size' => 'integer'];
    }

    /** @return BelongsTo<GalleryAlbum, $this> */
    public function album(): BelongsTo
    {
        return $this->belongsTo(GalleryAlbum::class, 'album_id');
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return BelongsToMany<GalleryTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(GalleryTag::class, 'gallery_tag_media_item');
    }

    /** @return BelongsToMany<FamilyMember, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(FamilyMember::class, 'family_member_media_item');
    }

    /** @return BelongsToMany<Pet, $this> */
    public function pets(): BelongsToMany
    {
        return $this->belongsToMany(Pet::class, 'media_item_pet');
    }

    /** @return BelongsToMany<GalleryPerson, $this> */
    public function people(): BelongsToMany
    {
        return $this->belongsToMany(GalleryPerson::class, 'gallery_person_media_item');
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasMany<MediaComment, $this> */
    public function comments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MediaComment::class);
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasMany<MediaReaction, $this> */
    public function reactions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MediaReaction::class);
    }

    public function scopeReady($query)
    {
        return $query->where('status', 'ready');
    }
}
