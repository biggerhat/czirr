<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * A party or get-together with a guest list, an optional potluck and a public RSVP link.
 *
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property \Carbon\Carbon $starts_at
 * @property string|null $location
 * @property string|null $host_name
 * @property string|null $description
 * @property bool $potluck
 * @property bool $rsvp_open
 * @property string $rsvp_token_hash
 * @property string $rsvp_token_enc
 * @property int|null $event_id
 */
class Gathering extends Model
{
    public const MAX_GUESTS = 200;

    protected $fillable = ['title', 'starts_at', 'location', 'host_name', 'description', 'potluck', 'rsvp_open'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'potluck' => 'boolean', 'rsvp_open' => 'boolean'];
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<User, $this> */
    public function owner(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<GatheringGuest, $this> */
    public function guests(): HasMany
    {
        return $this->hasMany(GatheringGuest::class);
    }

    /** @return HasMany<GatheringDish, $this> */
    public function dishes(): HasMany
    {
        return $this->hasMany(GatheringDish::class);
    }

    /** Make (or replace) the public link's token. Returns the plain token. */
    public function issueToken(): string
    {
        $token = Str::random(40);
        $this->rsvp_token_hash = hash('sha256', $token);
        $this->rsvp_token_enc = Crypt::encryptString($token);

        return $token;
    }

    public function token(): string
    {
        return Crypt::decryptString($this->rsvp_token_enc);
    }

    public static function findByToken(string $token): ?self
    {
        return self::where('rsvp_token_hash', hash('sha256', $token))->first();
    }
}
