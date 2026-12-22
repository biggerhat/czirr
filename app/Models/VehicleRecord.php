<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One service, repair or paperwork entry. `next_due_on` / `next_due_odometer` say when the same job is due again.
 *
 * @property int $id
 * @property int $user_id
 * @property int $vehicle_id
 * @property string $title
 * @property \Carbon\Carbon $occurred_on
 * @property \Carbon\Carbon|null $next_due_on
 * @property int|null $next_due_odometer
 */
class VehicleRecord extends Model
{
    protected $fillable = ['title', 'occurred_on', 'odometer', 'cost_cents', 'next_due_on', 'next_due_odometer', 'notes'];

    protected function casts(): array
    {
        return ['occurred_on' => 'date', 'next_due_on' => 'date', 'odometer' => 'integer', 'cost_cents' => 'integer', 'next_due_odometer' => 'integer'];
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
