<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Emergency access to the password vault: the vault key locked under a long random code that a trusted parent keeps
 * offline. The code alone is not enough: the parent has to ask, the family is told, and only after the waiting
 * period (and unless a parent cancels) can the code give them their own PIN-protected copy.
 *
 * @property int $id
 * @property int $user_id
 * @property int $grantee_user_id
 * @property int $wait_days
 * @property string $salt
 * @property int $ops
 * @property int $mem
 * @property string $wrapped
 * @property \Carbon\Carbon|null $requested_at
 * @property \Carbon\Carbon|null $available_at
 */
class VaultEmergency extends Model
{
    protected $table = 'vault_emergency';

    protected $guarded = ['*'];

    protected $hidden = ['salt', 'wrapped'];

    protected function casts(): array
    {
        return ['requested_at' => 'datetime', 'available_at' => 'datetime'];
    }
}
