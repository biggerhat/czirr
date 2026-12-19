<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $pet_id
 * @property \Carbon\Carbon $measured_on
 * @property string $weight_kg
 */
class PetWeight extends Model
{
    protected $fillable = ['measured_on', 'weight_kg'];

    protected function casts(): array
    {
        return ['measured_on' => 'date', 'weight_kg' => 'float'];
    }
}
