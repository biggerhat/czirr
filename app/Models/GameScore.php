<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One finished game on the family leaderboard. `user_id` is the family owner, `player_id` the login that played. Created only by
 * GameScoreController (nothing here is fillable).
 *
 * @property int $id
 * @property int $user_id
 * @property int $player_id
 * @property int|null $family_member_id
 * @property string $game
 * @property string $level
 * @property int $score
 */
class GameScore extends Model
{
    protected function casts(): array
    {
        return ['played_on' => 'date'];
    }
}
