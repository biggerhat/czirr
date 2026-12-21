<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property \Carbon\Carbon|null $last_synced_at
 */
class CalendarSubscription extends Model
{
    protected $fillable = ['name', 'url', 'color', 'last_synced_at', 'last_error'];

    /** The calendar palette (see lib/calendar.ts). */
    public const COLORS = ['blue', 'violet', 'pink', 'emerald', 'rose', 'amber', 'orange', 'cyan'];

    protected function casts(): array
    {
        return ['last_synced_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<Event, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }
}
