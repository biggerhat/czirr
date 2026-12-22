<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Notes and decisions from one week's family meeting.
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $notes
 */
class FamilyMeeting extends Model
{
    protected $fillable = ['week_of', 'notes'];

    protected function casts(): array
    {
        return ['week_of' => 'date'];
    }
}
