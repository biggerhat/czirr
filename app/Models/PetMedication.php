<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A scheduled medication or preventive (heartworm, flea/tick…) for a pet. Tracks and reminds only; no dosing advice.
 *
 * @property int $id
 * @property int $user_id
 * @property int $pet_id
 * @property string $name
 * @property list<string> $times
 * @property \Carbon\Carbon $starts_on
 * @property \Carbon\Carbon|null $ends_on
 * @property bool $is_active
 */
class PetMedication extends Model
{
    protected $fillable = ['name', 'dose', 'times', 'starts_on', 'ends_on', 'notes', 'is_active'];

    protected function casts(): array
    {
        return ['times' => 'array', 'starts_on' => 'date', 'ends_on' => 'date', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Pet, $this> */
    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }

    /** @return HasMany<PetMedicationDose, $this> */
    public function doses(): HasMany
    {
        return $this->hasMany(PetMedicationDose::class);
    }

    public function dueOn(string $date): bool
    {
        return $this->is_active
            && $this->starts_on->toDateString() <= $date
            && ($this->ends_on === null || $this->ends_on->toDateString() >= $date);
    }
}
