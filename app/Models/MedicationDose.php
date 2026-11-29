<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $medication_id
 * @property \Carbon\Carbon $scheduled_on
 * @property string $time
 * @property \Carbon\Carbon $given_at
 * @property int|null $given_by
 */
class MedicationDose extends Model
{
    protected $fillable = ['medication_id', 'scheduled_on', 'time', 'given_at', 'given_by'];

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
