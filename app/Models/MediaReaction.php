<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $media_item_id
 * @property int $reactor_id
 * @property string $emoji
 */
class MediaReaction extends Model
{
    public const EMOJI = ['❤️', '😂', '👍', '😮'];

    protected $fillable = ['emoji'];
}
