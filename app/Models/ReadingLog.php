<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One reading session: what was read, when, and (optionally) for how many minutes.
 *
 * @property int $id
 * @property int $user_id
 * @property int $family_member_id
 * @property string $title
 * @property \Carbon\Carbon $read_on
 * @property int|null $minutes
 * @property string|null $notes
 */
class ReadingLog extends Model
{
    protected $fillable = ['family_member_id', 'title', 'read_on', 'minutes', 'notes'];

    protected function casts(): array
    {
        return ['read_on' => 'date', 'minutes' => 'integer'];
    }
}
