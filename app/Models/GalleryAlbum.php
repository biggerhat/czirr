<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string|null $description
 * @property int|null $cover_item_id
 * @property int $sort_order
 */
class GalleryAlbum extends Model
{
    protected $fillable = ['name', 'description', 'cover_item_id', 'sort_order'];

    /** @return HasMany<MediaItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(MediaItem::class, 'album_id');
    }
}
