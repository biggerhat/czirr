<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A gift idea for a person and occasion, moving idea → bought → wrapped → given.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $family_member_id
 * @property string|null $recipient_name
 * @property string $title
 * @property string|null $occasion
 * @property \Carbon\Carbon|null $occasion_on
 * @property string|null $url
 * @property int|null $price_cents
 * @property string $status
 */
class GiftIdea extends Model
{
    public const STATUSES = ['idea', 'bought', 'wrapped', 'given'];

    protected $fillable = ['family_member_id', 'recipient_name', 'title', 'occasion', 'occasion_on', 'url', 'price_cents', 'status', 'notes'];

    protected function casts(): array
    {
        return ['occasion_on' => 'date', 'price_cents' => 'integer'];
    }

    /** @return BelongsTo<FamilyMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class, 'family_member_id');
    }
}
