<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A book on the family bookshelf. `user_id` isn't fillable: set it from the family owner.
 *
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property string|null $author
 * @property int|null $year
 * @property string|null $isbn
 * @property int|null $cover_id
 */
class Book extends Model
{
    protected $fillable = ['title', 'author', 'year', 'isbn', 'cover_id'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'cover_id' => 'integer'];
    }

    /** @return HasMany<ShelfEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(ShelfEntry::class);
    }
}
