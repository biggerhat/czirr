<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $ride_id
 * @property \Carbon\Carbon $date
 * @property int|null $driver_member_id
 */
class RideOverride extends Model
{
    protected $fillable = ['ride_id', 'date', 'driver_member_id'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
