<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 */
class GalleryTag extends Model
{
    /** Other families get a 404, not a 403 (see EnsureOwnsRouteModels). */
    public const NOT_FOUND_ACROSS_FAMILIES = true;

    protected $fillable = ['name'];

    /** @return BelongsToMany<MediaItem, $this> */
    public function items(): BelongsToMany
    {
        return $this->belongsToMany(MediaItem::class, 'gallery_tag_media_item');
    }
}
