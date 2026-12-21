<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property int $place_id
 * @property string $label
 * @property string $url
 */
class PlaceLink extends Model
{
    protected $fillable = ['label', 'url'];
}
