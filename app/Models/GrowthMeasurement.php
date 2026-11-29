<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $family_member_id
 * @property \Carbon\Carbon $measured_on
 * @property string|null $height_cm
 * @property string|null $weight_kg
 * @property string|null $head_cm
 * @property string|null $notes
 */
class GrowthMeasurement extends Model
{
    protected $fillable = ['family_member_id', 'measured_on', 'height_cm', 'weight_kg', 'head_cm', 'notes'];

    protected function casts(): array
    {
        return ['measured_on' => 'date'];
    }

    /** @return BelongsTo<FamilyMember, $this> */
    public function familyMember(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class);
    }
}
