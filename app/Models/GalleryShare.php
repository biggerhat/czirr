<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/**
 * A public (unguessable-link) share of an album or hand-picked items. The plain token is
 * only returned when the link is created; just its hash is stored.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $album_id
 * @property string $name
 * @property \Carbon\CarbonInterface|null $expires_at
 * @property bool $allow_download
 * @property int $view_count
 */
class GalleryShare extends Model
{
    protected $fillable = ['created_by', 'album_id', 'name', 'token_hash', 'expires_at', 'allow_download'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'last_viewed_at' => 'datetime', 'allow_download' => 'boolean'];
    }

    /** @return array{0: self, 1: string} the share and its one-time plain token */
    public static function issue(int $ownerId, array $attributes): array
    {
        $token = Str::random(40);
        $share = new self($attributes + ['token_hash' => hash('sha256', $token)]);
        $share->user_id = $ownerId;
        $share->save();

        return [$share, $token];
    }

    public static function findByToken(string $token): ?self
    {
        $share = self::where('token_hash', hash('sha256', $token))->first();

        return $share && ! $share->expired() ? $share : null;
    }

    public function expired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** @return BelongsTo<GalleryAlbum, $this> */
    public function album(): BelongsTo
    {
        return $this->belongsTo(GalleryAlbum::class, 'album_id');
    }

    /** @return BelongsToMany<MediaItem, $this> */
    public function items(): BelongsToMany
    {
        return $this->belongsToMany(MediaItem::class, 'gallery_share_media_item');
    }

    /** The ready media this link exposes. */
    public function media()
    {
        return $this->album_id
            ? MediaItem::where('user_id', $this->user_id)->where('album_id', $this->album_id)->ready()
            : MediaItem::where('user_id', $this->user_id)->ready()->whereIn('id', $this->items()->select('media_items.id'));
    }
}
