<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A potluck item: either wanted by the host and still open, or claimed by a guest (or named by the host).
 *
 * @property int $id
 * @property int $gathering_id
 * @property string $name
 * @property string|null $category
 * @property int|null $guest_id
 * @property string|null $brought_by
 */
class GatheringDish extends Model
{
    public const CATEGORIES = ['main', 'side', 'dessert', 'drink', 'other'];

    protected $fillable = ['name', 'category', 'brought_by'];

    public function isTaken(): bool
    {
        return $this->guest_id !== null || $this->brought_by !== null;
    }
}
