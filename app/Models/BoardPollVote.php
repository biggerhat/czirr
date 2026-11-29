<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $board_post_id
 * @property int $user_id
 * @property int $option_index
 */
class BoardPollVote extends Model
{
    protected $fillable = ['user_id', 'option_index'];

    /** @return BelongsTo<User, $this> */
    public function voter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
