<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A "Something looks wrong" note. `user_id` (the family owner) isn't fillable: set it from the request's family.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $reporter_id
 * @property string $path
 * @property string $note
 * @property string|null $device
 * @property \Illuminate\Support\Carbon|null $resolved_at
 */
class ProblemReport extends Model
{
    protected $fillable = ['path', 'note', 'device'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }
}
