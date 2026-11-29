<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $family_member_id
 * @property numeric-string $weekly_amount
 * @property numeric-string $per_point
 * @property int $pay_day
 * @property \Carbon\Carbon|null $last_paid_on
 * @property bool $is_active
 */
class Allowance extends Model
{
    protected $fillable = ['family_member_id', 'weekly_amount', 'per_point', 'pay_day', 'is_active'];

    protected function casts(): array
    {
        return [
            'weekly_amount' => 'decimal:2', 'per_point' => 'decimal:3', 'pay_day' => 'integer',
            'last_paid_on' => 'date', 'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<FamilyMember, $this> */
    public function familyMember(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class);
    }
}
