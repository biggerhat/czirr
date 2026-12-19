<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One dated entry in a pet's file: a vaccine, vet visit, grooming, boarding, supplies… Optionally with a cost and a
 * "next due" date that drives reminders and the dashboard Heads up card.
 *
 * @property int $id
 * @property int $user_id
 * @property int $pet_id
 * @property string $kind
 * @property string $title
 * @property \Carbon\Carbon $occurred_on
 * @property \Carbon\Carbon|null $next_due_on
 * @property int|null $cost_cents
 */
class PetRecord extends Model
{
    public const KINDS = ['vaccination', 'vet_visit', 'procedure', 'preventive', 'grooming', 'boarding', 'training', 'supplies', 'insurance', 'other'];

    protected $fillable = ['kind', 'title', 'occurred_on', 'next_due_on', 'provider', 'cost_cents', 'notes'];

    protected function casts(): array
    {
        return ['occurred_on' => 'date', 'next_due_on' => 'date', 'cost_cents' => 'integer'];
    }

    /** @return BelongsTo<Pet, $this> */
    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }
}
