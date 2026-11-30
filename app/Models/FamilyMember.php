<?php

namespace App\Models;

use App\Enums\FamilyRole;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property-read User|null $linkedUser
 * @property-read string $display_name
 * @property string|null $avatar_path
 * @property-read string|null $avatar_url
 */
class FamilyMember extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'nickname',
        'role',
        'color',
        'linked_user_id',
        'birthdate',
        'sex',
    ];

    /** The raw storage path stays server-side; the page gets `avatar_url` (null → show initials). */
    protected $hidden = ['avatar_path'];

    protected $appends = ['avatar_url'];

    protected static function booted(): void
    {
        static::deleting(fn (self $m) => \App\Support\PrivatePhoto::delete($m->avatar_path));
    }

    protected $casts = [
        'role' => FamilyRole::class,
        'birthdate' => 'date:Y-m-d',
    ];

    protected function avatarUrl(): Attribute
    {
        // The timestamp busts the browser cache when the photo changes.
        return Attribute::get(fn () => $this->avatar_path ? "/family/{$this->id}/avatar?v=".$this->updated_at->timestamp : null);
    }

    protected function displayName(): Attribute
    {
        return Attribute::get(fn () => $this->nickname ?? $this->name);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function linkedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'linked_user_id');
    }

    public function events(): BelongsToMany
    {
        return $this->belongsToMany(Event::class, 'event_family_member')
            ->withTimestamps();
    }

    /** @return BelongsToMany<MediaItem, $this> Gallery photos/videos this person is tagged in. */
    public function mediaItems(): BelongsToMany
    {
        return $this->belongsToMany(MediaItem::class, 'family_member_media_item');
    }

    /** @return HasMany<GrowthMeasurement, $this> */
    public function growthMeasurements(): HasMany
    {
        return $this->hasMany(GrowthMeasurement::class);
    }

    /** Keeps a yearly all-day "X's Birthday" calendar event (with a 1-day-before reminder) in step with the birth date. */
    public function syncBirthdayEvent(): void
    {
        $existing = Event::where('family_member_id', $this->id)->first();

        if (! $this->birthdate) {
            $existing?->delete();

            return;
        }

        $dob = $this->birthdate;
        $startsAt = \Illuminate\Support\Carbon::create($dob->year, $dob->month, $dob->day, 12, 0, 0, 'UTC');
        $data = [
            'title' => "{$this->display_name}'s Birthday",
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy(),
            'is_all_day' => true,
            'rrule' => 'FREQ=YEARLY',
        ];

        if ($existing) {
            $existing->update($data);
        } else {
            Event::create([...$data, 'user_id' => $this->user_id, 'family_member_id' => $this->id, 'reminder_minutes' => 1440]);
        }
    }

    public function choreCompletions(): HasMany
    {
        return $this->hasMany(ChoreCompletion::class);
    }
}
