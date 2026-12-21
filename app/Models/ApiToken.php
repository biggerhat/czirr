<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property list<string> $abilities
 * @property \Carbon\Carbon|null $expires_at
 * @property \Carbon\Carbon|null $last_used_at
 */
class ApiToken extends Model
{
    public const PREFIX = 'czt_';

    /** What a token may be allowed to do. The owner's own permissions still apply on top. */
    public const ABILITIES = [
        'today:read' => "Read today's events, chores, meals and bills",
        'lists:add' => 'Add items to a list',
        'pets:log' => 'Log a pet activity (fed, walked, …)',
        'notify:send' => 'Send the family a notification (for webhooks like "garage door open")',
    ];

    public const MAX_PER_USER = 10;

    protected $fillable = ['name', 'abilities', 'expires_at'];

    protected function casts(): array
    {
        return ['abilities' => 'array', 'last_used_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    /** @return array{0: self, 1: string} the stored token and the plain text (shown once) */
    public static function issue(User $user, string $name, array $abilities, ?\DateTimeInterface $expiresAt): array
    {
        $plain = self::PREFIX.Str::random(40);
        $token = new self(['name' => $name, 'abilities' => array_values($abilities), 'expires_at' => $expiresAt]);
        $token->user_id = $user->id;
        $token->token_hash = self::hash($plain);
        $token->save();

        return [$token, $plain];
    }

    public function can(string $ability): bool
    {
        return in_array($ability, $this->abilities, true);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
