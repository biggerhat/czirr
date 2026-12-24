<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $family_member_id
 * @property \Carbon\Carbon $logged_on
 * @property string $kind
 * @property int $minutes
 * @property string|null $note
 * @property int|null $created_by
 */
class MovementLog extends Model
{
    protected $fillable = ['family_member_id', 'logged_on', 'kind', 'minutes', 'note'];

    protected function casts(): array
    {
        return ['logged_on' => 'date', 'minutes' => 'integer'];
    }

    /** @return BelongsTo<FamilyMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class, 'family_member_id');
    }
}
