<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One dated entry in a pet's file: a vaccine, vet visit, grooming, boarding, supplies… Optionally with a cost and a
 * "next due" date that drives reminders and the dashboard Heads up card.
 *
 * @property int $id
 * @property int $user_id
 * @property int $pet_id
 * @property string $kind
 * @property string $title
 * @property \Carbon\Carbon $occurred_on
 * @property \Carbon\Carbon|null $next_due_on
 * @property int|null $cost_cents
 */
class PetRecord extends Model
{
    public const KINDS = ['vaccination', 'vet_visit', 'procedure', 'preventive', 'grooming', 'boarding', 'training', 'supplies', 'insurance', 'other'];

    protected static function booted(): void
    {
        static::saved(fn (self $r) => $r->syncCalendarEvent());
    }

    protected $fillable = ['kind', 'title', 'occurred_on', 'next_due_on', 'provider', 'cost_cents', 'notes'];

    protected function casts(): array
    {
        return ['occurred_on' => 'date', 'next_due_on' => 'date', 'cost_cents' => 'integer'];
    }

    /** @return BelongsTo<Pet, $this> */
    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }

    /**
     * Keep an all-day "next due" event on the family calendar. Only the newest record of each title keeps one:
     * renewing a vaccine retires the old due date (same rule as the Heads up card).
     */
    public function syncCalendarEvent(): void
    {
        $this->loadMissing('pet:id,name');

        $newer = static::where('pet_id', $this->pet_id)->where('title', $this->title)
            ->where(fn ($q) => $q->whereCalendarDay('occurred_on', '>', $this->occurred_on->toDateString())
                ->orWhere(fn ($q) => $q->whereCalendarDay('occurred_on', $this->occurred_on->toDateString())->where('id', '>', $this->id)))
            ->exists();

        if (! $newer) {
            // This is now the latest of its kind: older records of the same title no longer keep a due date.
            Event::whereIn('pet_record_id', static::where('pet_id', $this->pet_id)->where('title', $this->title)->where('id', '!=', $this->id)->select('id'))->delete();
        }

        $existing = Event::where('pet_record_id', $this->id)->first();
        if ($this->next_due_on === null || $newer) {
            $existing?->delete();

            return;
        }

        $at = \Illuminate\Support\Carbon::create($this->next_due_on->year, $this->next_due_on->month, $this->next_due_on->day, 12, 0, 0, 'UTC');
        $data = ['title' => "{$this->pet->name}: {$this->title} due", 'starts_at' => $at, 'ends_at' => $at->copy(), 'is_all_day' => true, 'source' => 'pet'];

        if ($existing) {
            $existing->update($data);
        } else {
            $event = new Event([...$data, 'user_id' => $this->user_id]);
            $event->pet_record_id = $this->id;
            $event->save();
        }
    }
}
