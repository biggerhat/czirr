<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property int $target_minutes
 * @property \Carbon\Carbon $starts_on
 * @property \Carbon\Carbon $ends_on
 * @property string|null $reward
 * @property \Carbon\Carbon|null $completed_at
 */
class MovementChallenge extends Model
{
    protected $fillable = ['title', 'target_minutes', 'starts_on', 'ends_on', 'reward'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'completed_at' => 'datetime', 'target_minutes' => 'integer'];
    }
}
