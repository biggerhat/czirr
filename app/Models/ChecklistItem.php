<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One line of a person's "before we leave" list (lunch, library book, gym bag), on some or all weekdays.
 *
 * @property int $id
 * @property int $user_id
 * @property int $family_member_id
 * @property string $title
 * @property list<int>|null $days
 * @property int $sort
 */
class ChecklistItem extends Model
{
    protected $fillable = ['family_member_id', 'title', 'days'];

    protected function casts(): array
    {
        return ['days' => 'array'];
    }

    public function ticks(): HasMany
    {
        return $this->hasMany(ChecklistTick::class);
    }

    public function appliesOn(int $isoWeekday): bool
    {
        return $this->days === null || $this->days === [] || in_array($isoWeekday, $this->days, true);
    }
}
