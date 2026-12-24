<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A short note a parent writes on one person's weekly report card.
 *
 * @property int $id
 * @property int $user_id
 * @property int $family_member_id
 * @property \Carbon\Carbon $week_of
 * @property string $body
 * @property int|null $author_id
 */
class ReportCardNote extends Model
{
    protected $fillable = [];

    protected function casts(): array
    {
        return ['week_of' => 'date'];
    }
}
