<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One person's private weight entry (always kg). Only ever read through the owner's own login.
 *
 * @property int $id
 * @property int $user_id
 * @property \Carbon\Carbon $weighed_on
 * @property string $weight_kg
 */
class PersonalWeight extends Model
{
    protected $fillable = ['weighed_on', 'weight_kg'];

    protected function casts(): array
    {
        return ['weighed_on' => 'date', 'weight_kg' => 'encrypted'];
    }
}
