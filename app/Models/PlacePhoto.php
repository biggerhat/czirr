<?php

namespace App\Models;

use App\Support\PrivatePhoto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $place_id
 * @property string $path
 */
class PlacePhoto extends Model
{
    /** The storage path never leaves the server; pages get {@see url()}. */
    protected $hidden = ['path'];

    protected static function booted(): void
    {
        static::deleting(function (self $p) {
            PrivatePhoto::delete($p->path);
            Place::where('id', $p->place_id)->where('cover_photo_id', $p->id)->update(['cover_photo_id' => null]);
        });
    }

    /** @return BelongsTo<Place, $this> */
    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    public function url(): string
    {
        return route('places.photos.show', $this->id, false);
    }
}
