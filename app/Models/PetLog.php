<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A quick activity tap: fed, walked, potty, groomed…
 *
 * @property int $id
 * @property int $pet_id
 * @property string $kind
 * @property \Carbon\Carbon $logged_at
 * @property int|null $minutes
 */
class PetLog extends Model
{
    public const KINDS = ['feeding', 'water', 'treat', 'walk', 'potty', 'play', 'groom', 'bath', 'litter', 'other'];

    protected $fillable = ['kind', 'logged_at', 'minutes', 'notes'];

    protected function casts(): array
    {
        return ['logged_at' => 'datetime', 'minutes' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_by');
    }

    /** @return BelongsTo<Pet, $this> */
    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }
}
