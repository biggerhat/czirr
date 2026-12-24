<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A place the family wants to remember: a park, a playground, a trail…
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $author_id
 * @property string $name
 * @property string $category
 * @property string $status
 * @property bool $is_favorite
 * @property int|null $rating
 * @property string|null $address
 * @property float|null $lat
 * @property float|null $lon
 * @property string|null $best_for
 * @property list<string>|null $amenities
 * @property string|null $notes
 * @property int|null $cover_photo_id
 * @property-read string|null $visits_max_visited_on (set by `withMax` on the list page)
 */
class Place extends Model
{
    public const CATEGORIES = ['park', 'playground', 'trail', 'water', 'restaurant', 'family', 'other'];

    public const STATUSES = ['want', 'been'];

    /** @var array<string, string> key => label */
    public const AMENITIES = [
        'restrooms' => 'Restrooms',
        'shade' => 'Shade',
        'fenced' => 'Fenced',
        'parking' => 'Easy parking',
        'free' => 'Free',
        'dogs' => 'Dog-friendly',
        'water' => 'Water play',
        'accessible' => 'Accessible',
    ];

    public const MAX_PHOTOS = 12;

    protected $fillable = ['name', 'category', 'status', 'is_favorite', 'rating', 'address', 'lat', 'lon', 'best_for', 'amenities', 'notes', 'cover_photo_id'];

    protected static function booted(): void
    {
        // The rows cascade in the database (no model events), so remove the files here.
        static::deleting(fn (self $p) => $p->photos->each->delete());
    }

    protected function casts(): array
    {
        return ['is_favorite' => 'boolean', 'amenities' => 'array', 'rating' => 'integer', 'lat' => 'float', 'lon' => 'float'];
    }

    /** @return HasMany<PlacePhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(PlacePhoto::class);
    }

    /** @return HasMany<PlaceLink, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(PlaceLink::class);
    }

    /** @return HasMany<PlaceVisit, $this> */
    public function visits(): HasMany
    {
        return $this->hasMany(PlaceVisit::class);
    }
}
