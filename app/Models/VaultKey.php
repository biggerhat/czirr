<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One person's locked copy of the family vault key. Only a correct PIN opens it.
 *
 * @property int $id
 * @property int $user_id
 * @property int $member_user_id
 * @property string $salt
 * @property int $ops
 * @property int $mem
 * @property string $wrapped
 */
class VaultKey extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['salt', 'wrapped'];
}
