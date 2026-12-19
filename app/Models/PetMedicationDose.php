<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property \Carbon\Carbon $scheduled_on
 * @property string $time
 * @property \Carbon\Carbon $given_at
 */
class PetMedicationDose extends Model
{
    // user_id / given_by are set explicitly by the controller, never mass-assigned.
    protected $fillable = ['scheduled_on', 'time', 'given_at'];

    protected function casts(): array
    {
        return ['scheduled_on' => 'date', 'given_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function giver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'given_by');
    }
}
