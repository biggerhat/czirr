<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A family car, bike or boat, with its service history.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property int|null $odometer
 * @property bool $is_active
 */
class Vehicle extends Model
{
    protected $fillable = ['name', 'make', 'model', 'year', 'plate', 'vin', 'odometer', 'notes', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'year' => 'integer', 'odometer' => 'integer', 'recalls_seen' => 'array', 'recalls_checked_at' => 'datetime'];
    }

    /** @return HasMany<VehicleRecord, $this> */
    public function records(): HasMany
    {
        return $this->hasMany(VehicleRecord::class);
    }
}
