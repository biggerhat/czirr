<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $checklist_item_id
 * @property \Carbon\Carbon $on
 */
class ChecklistTick extends Model
{
    protected $fillable = ['on'];

    protected function casts(): array
    {
        return ['on' => 'date'];
    }
}
