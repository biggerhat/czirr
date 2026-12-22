<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Homework / a project (`assignment`) or a permission slip / form to sign and return (`form`).
 *
 * @property int $id
 * @property int $user_id
 * @property int $family_member_id
 * @property string $kind
 * @property string $title
 * @property string|null $subject
 * @property \Carbon\Carbon|null $due_on
 * @property string|null $notes
 * @property \Carbon\Carbon|null $done_at
 */
class SchoolItem extends Model
{
    public const KINDS = ['assignment', 'form'];

    protected $fillable = ['family_member_id', 'kind', 'title', 'subject', 'due_on', 'notes'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'done_at' => 'datetime'];
    }

    /** @return BelongsTo<FamilyMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class, 'family_member_id');
    }
}
