<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * "This member held this assignment on every date before held_until" — written when a rotation
 * hands the assignment to someone else.
 *
 * @property int $id
 * @property int $chore_assignment_id
 * @property int $family_member_id
 * @property \Carbon\Carbon $held_until
 */
class ChoreAssignmentHolder extends Model
{
    public $timestamps = false;

    protected $fillable = ['chore_assignment_id', 'family_member_id', 'held_until'];

    protected function casts(): array
    {
        return ['held_until' => 'date'];
    }
}
