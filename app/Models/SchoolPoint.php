<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Points a parent approved for finished school work. Not fillable on purpose: only SchoolPointsService writes them.
 *
 * @property int $id
 * @property int $user_id
 * @property int $family_member_id
 * @property int|null $school_item_id
 * @property int|null $reading_log_id
 * @property int $points
 * @property string $reason
 * @property int|null $approved_by
 * @property \Carbon\Carbon $awarded_at
 */
class SchoolPoint extends Model
{
    protected $fillable = [];

    protected function casts(): array
    {
        return ['awarded_at' => 'datetime'];
    }

    /** @return BelongsTo<FamilyMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class, 'family_member_id');
    }
}
