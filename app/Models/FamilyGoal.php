<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A target the whole family works towards together with chore points ("500 points → pizza night").
 *
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property int $target_points
 * @property string|null $reward
 * @property \Carbon\Carbon $starts_on
 * @property \Carbon\Carbon|null $completed_at
 */
class FamilyGoal extends Model
{
    protected $fillable = ['title', 'target_points', 'reward', 'starts_on'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'completed_at' => 'datetime'];
    }
}
