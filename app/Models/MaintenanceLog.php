<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property \Carbon\Carbon $done_on
 * @property string|null $note
 * @property int|null $done_by
 */
class MaintenanceLog extends Model
{
    protected $fillable = ['done_on', 'note'];

    protected function casts(): array
    {
        return ['done_on' => 'date'];
    }

    /** @return BelongsTo<User, $this> */
    public function doer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }
}
