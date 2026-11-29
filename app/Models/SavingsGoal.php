<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Something a family member is saving towards, measured against their savings balance.
 *
 * @property int $id
 * @property int $user_id
 * @property int $family_member_id
 * @property string $name
 * @property numeric-string $target
 * @property \Carbon\Carbon|null $reached_at
 */
class SavingsGoal extends Model
{
    protected $fillable = ['family_member_id', 'name', 'target'];

    protected function casts(): array
    {
        return ['target' => 'decimal:2', 'reached_at' => 'datetime'];
    }
}
