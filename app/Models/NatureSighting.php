<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A species the family has spotted (nature bingo). Name and photo come from the server's own iNaturalist lookup,
 * never from the browser.
 *
 * @property int $id
 * @property int $user_id
 * @property int $taxon_id
 * @property string $group
 * @property string $name
 * @property string|null $scientific
 * @property string|null $photo_url
 * @property int|null $family_member_id
 * @property \Carbon\Carbon $seen_on
 */
class NatureSighting extends Model
{
    protected $fillable = ['taxon_id', 'group', 'name', 'scientific', 'photo_url', 'family_member_id', 'seen_on'];

    protected function casts(): array
    {
        return ['seen_on' => 'date'];
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<FamilyMember, $this> */
    public function member(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(FamilyMember::class, 'family_member_id');
    }
}
