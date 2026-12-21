<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property int $place_id
 * @property \Carbon\Carbon $visited_on
 * @property string|null $note
 */
class PlaceVisit extends Model
{
    protected $fillable = ['visited_on', 'note'];

    protected function casts(): array
    {
        return ['visited_on' => 'date'];
    }
}
