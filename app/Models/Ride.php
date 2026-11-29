<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A weekly drop-off / pick-up with a default driver.
 *
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property string $kind
 * @property int $day_of_week
 * @property string $time
 * @property int|null $rider_member_id
 * @property int|null $driver_member_id
 * @property string|null $place
 * @property string|null $notes
 * @property \Carbon\Carbon $starts_on
 * @property \Carbon\Carbon|null $ends_on
 */
class Ride extends Model
{
    protected $fillable = ['title', 'kind', 'day_of_week', 'time', 'rider_member_id', 'driver_member_id', 'place', 'notes', 'starts_on', 'ends_on'];

    protected function casts(): array
    {
        return ['day_of_week' => 'integer', 'starts_on' => 'date', 'ends_on' => 'date'];
    }

    /** @return BelongsTo<FamilyMember, $this> */
    public function rider(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class, 'rider_member_id');
    }

    /** @return BelongsTo<FamilyMember, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class, 'driver_member_id');
    }

    /** @return HasMany<RideOverride, $this> */
    public function overrides(): HasMany
    {
        return $this->hasMany(RideOverride::class);
    }

    public function runsOn(string $date): bool
    {
        return \Carbon\Carbon::parse($date)->dayOfWeek === $this->day_of_week
            && $this->starts_on->toDateString() <= $date
            && ($this->ends_on === null || $this->ends_on->toDateString() >= $date);
    }
}
