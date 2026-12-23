<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The family's link to one Google calendar (the owner's). The refresh token is encrypted at rest.
 *
 * @property \Carbon\Carbon|null $last_synced_at
 */
class GoogleCalendarConnection extends Model
{
    protected $fillable = ['google_email', 'calendar_id', 'sync_token', 'last_synced_at', 'last_error'];

    protected $hidden = ['refresh_token', 'sync_token'];

    protected function casts(): array
    {
        return ['refresh_token' => 'encrypted', 'last_synced_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
