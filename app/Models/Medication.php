<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A scheduled medication for one family member. This only tracks and reminds; it gives no dosing advice.
 *
 * @property int $id
 * @property int $user_id
 * @property int $family_member_id
 * @property string $name
 * @property string|null $dose
 * @property list<string> $times
 * @property \Carbon\Carbon $starts_on
 * @property \Carbon\Carbon|null $ends_on
 * @property string|null $notes
 * @property bool $is_active
 */
class Medication extends Model
{
    protected $fillable = ['family_member_id', 'name', 'dose', 'times', 'starts_on', 'ends_on', 'notes', 'is_active'];

    protected function casts(): array
    {
        return ['times' => 'array', 'starts_on' => 'date', 'ends_on' => 'date', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<FamilyMember, $this> */
    public function familyMember(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class);
    }

    /** @return HasMany<MedicationDose, $this> */
    public function doses(): HasMany
    {
        return $this->hasMany(MedicationDose::class);
    }

    /** Is it being taken on this (local) date? */
    public function dueOn(string $date): bool
    {
        return $this->is_active
            && $this->starts_on->toDateString() <= $date
            && ($this->ends_on === null || $this->ends_on->toDateString() >= $date);
    }
}
