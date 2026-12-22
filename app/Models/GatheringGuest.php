<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $gathering_id
 * @property string $name
 * @property string $status
 * @property int $party_size
 * @property string|null $note
 * @property string $source
 */
class GatheringGuest extends Model
{
    public const STATUSES = ['pending', 'yes', 'no', 'maybe'];

    protected $fillable = ['name', 'status', 'party_size', 'note'];

    protected function casts(): array
    {
        return ['party_size' => 'integer'];
    }
}
