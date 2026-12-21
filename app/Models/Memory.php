<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A family journal entry: something a kid said, a memory, or a milestone.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $author_id
 * @property int|null $family_member_id
 * @property string $kind
 * @property string|null $title
 * @property string $body
 * @property \Carbon\Carbon $happened_on
 */
class Memory extends Model
{
    public const MAX_PHOTOS = 12;

    public const KINDS = ['quote', 'memory', 'milestone'];

    protected $fillable = ['author_id', 'family_member_id', 'kind', 'title', 'body', 'happened_on'];

    protected function casts(): array
    {
        return ['happened_on' => 'date'];
    }

    /** @return BelongsTo<FamilyMember, $this> */
    public function speaker(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class, 'family_member_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * Gallery items attached to this entry (ready ones only).
     *
     * @return BelongsToMany<MediaItem, $this>
     */
    public function photos(): BelongsToMany
    {
        return $this->belongsToMany(MediaItem::class, 'memory_media_item')->where('media_items.status', 'ready');
    }

    /** @return BelongsToMany<FamilyMember, $this> */
    public function people(): BelongsToMany
    {
        return $this->belongsToMany(FamilyMember::class, 'memory_family_member');
    }

    /** How old the speaker was on the day, e.g. "4y 2m" or "7 months" (null without a birth date). */
    public function speakerAge(): ?string
    {
        $birth = $this->speaker?->birthdate;
        if (! $birth || $birth->gt($this->happened_on)) {
            return null;
        }

        $months = (int) floor(\App\Services\GrowthReference::ageMonths($birth, $this->happened_on));
        if ($months < 1) {
            return 'newborn';
        }
        if ($months < 24) {
            return $months.($months === 1 ? ' month' : ' months');
        }

        $years = intdiv($months, 12);
        $rest = $months % 12;

        return $rest ? "{$years}y {$rest}m" : "{$years}y";
    }
}
