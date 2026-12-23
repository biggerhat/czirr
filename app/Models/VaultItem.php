<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A saved login. Everything about it lives in `payload`, sealed with the vault key (see VaultService), so the
 * database, a backup or the app key alone reveal nothing.
 *
 * @property int $id
 * @property int $user_id
 * @property string $payload
 */
class VaultItem extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['payload'];
}
