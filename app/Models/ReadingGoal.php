<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * How many books one person hopes to finish in a year.
 *
 * @property int $id
 * @property int $user_id
 * @property int $family_member_id
 * @property int $year
 * @property int $target
 */
class ReadingGoal extends Model
{
    protected $fillable = ['family_member_id', 'year', 'target'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'target' => 'integer'];
    }
}
