<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One dated entry in a person's health file: a vaccine, check-up, dental visit… with an optional "next due" date.
 *
 * @property int $id
 * @property int $user_id
 * @property int $family_member_id
 * @property string $kind
 * @property string $title
 * @property \Carbon\Carbon $occurred_on
 * @property string|null $provider
 * @property \Carbon\Carbon|null $next_due_on
 * @property string|null $notes
 */
class HealthRecord extends Model
{
    public const KINDS = ['vaccine', 'checkup', 'dental', 'vision', 'specialist', 'illness', 'other'];

    protected $fillable = ['family_member_id', 'kind', 'title', 'occurred_on', 'provider', 'next_due_on', 'notes'];

    protected function casts(): array
    {
        return ['occurred_on' => 'date', 'next_due_on' => 'date'];
    }

    /** @return BelongsTo<FamilyMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class, 'family_member_id');
    }

    /**
     * Records whose next-due date still matters: not retired by a newer record with the same title for the same person.
     *
     * @param  \Illuminate\Support\Collection<int, HealthRecord>  $all  everything for the family (or one person)
     * @return \Illuminate\Support\Collection<int, HealthRecord>
     */
    public static function openDue(\Illuminate\Support\Collection $all): \Illuminate\Support\Collection
    {
        return $all->filter(fn (HealthRecord $r) => $r->next_due_on !== null
            && ! $all->contains(fn (HealthRecord $n) => $n->family_member_id === $r->family_member_id
                && $n->title === $r->title && $n->occurred_on->gt($r->occurred_on)))->values();
    }
}
