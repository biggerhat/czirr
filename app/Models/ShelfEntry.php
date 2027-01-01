<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person's place with one book.
 *
 * @property int $id
 * @property int $user_id
 * @property int $book_id
 * @property int $family_member_id
 * @property int|null $recommended_by
 * @property string $status
 * @property int|null $rating
 * @property string|null $review
 * @property \Carbon\Carbon|null $finished_on
 */
class ShelfEntry extends Model
{
    public const STATUSES = ['want', 'reading', 'finished'];

    protected $fillable = ['family_member_id', 'recommended_by', 'status', 'rating', 'review', 'finished_on'];

    protected function casts(): array
    {
        return ['rating' => 'integer', 'finished_on' => 'date'];
    }

    /** @return BelongsTo<Book, $this> */
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }
}
