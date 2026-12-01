<?php

namespace App\Models;

use App\Casts\RichTextCast;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A recurring household chore that isn't a daily chore: furnace filter, oil change, vet visit…
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $category
 * @property string|null $notes
 * @property int $interval_count
 * @property string $interval_unit
 * @property \Carbon\Carbon|null $last_done_on
 * @property \Carbon\Carbon $next_due_on
 * @property int|null $family_member_id
 */
class MaintenanceTask extends Model
{
    public const UNITS = ['days', 'weeks', 'months', 'years'];

    public const CATEGORIES = ['home', 'car', 'pet', 'health', 'other'];

    protected $fillable = ['name', 'category', 'notes', 'interval_count', 'interval_unit', 'next_due_on', 'family_member_id'];

    protected function casts(): array
    {
        return [
            'last_done_on' => 'date', 'next_due_on' => 'date',
            'notes' => RichTextCast::class,
        ];
    }

    /** @return BelongsTo<FamilyMember, $this> */
    public function familyMember(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class);
    }

    /** @return HasMany<MaintenanceLog, $this> */
    public function logs(): HasMany
    {
        return $this->hasMany(MaintenanceLog::class)->orderByDesc('done_on')->orderByDesc('id');
    }

    /** The due date that follows doing it on $date. */
    public function dueAfter(CarbonInterface $date): \Carbon\Carbon
    {
        $d = \Carbon\Carbon::instance($date)->startOfDay();
        $n = $this->interval_count;

        return match ($this->interval_unit) {
            'days' => $d->addDays($n),
            'weeks' => $d->addWeeks($n),
            'years' => $d->addYearsNoOverflow($n),
            default => $d->addMonthsNoOverflow($n),
        };
    }
}
