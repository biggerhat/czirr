<?php

namespace App\Services;

use App\Models\User;
use App\Models\VaultEmergency;
use App\Models\VaultItem;
use App\Models\VaultKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/**
 * The family's password vault. A random 32-byte vault key seals every item (libsodium secretbox). That key is never
 * stored in the clear: each person holds a copy locked by a key derived (Argon2id) from their own PIN. Unlocking
 * keeps the vault key in the session, encrypted with the app key, until the idle timeout. A database copy, a backup
 * or the app key on its own therefore reveals nothing; the server can read items only while someone has unlocked it.
 * Forget every PIN and the items are gone for good: that is the point.
 */
class VaultService
{
    public const MAX_ATTEMPTS = 5;

    public const LOCKOUT_SECONDS = 900;

    public static function exists(int $ownerId): bool
    {
        return VaultKey::where('user_id', $ownerId)->exists();
    }

    public static function hasKey(User $user): bool
    {
        return VaultKey::where('user_id', $user->familyOwnerId())->where('member_user_id', $user->id)->exists();
    }

    /** Starts the family's vault with this person's PIN. */
    public static function create(User $user, string $pin): void
    {
        self::grant($user->familyOwnerId(), $user->id, random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES), $pin);
    }

    /** Locks a copy of the vault key for a person under their PIN (replacing any earlier copy). */
    public static function grant(int $ownerId, int $memberUserId, string $vaultKey, string $pin): void
    {
        $salt = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
        $ops = (int) config('vault.ops');
        $mem = (int) config('vault.mem');

        $row = VaultKey::where('user_id', $ownerId)->where('member_user_id', $memberUserId)->first() ?? new VaultKey;
        $row->forceFill([
            'user_id' => $ownerId,
            'member_user_id' => $memberUserId,
            'salt' => base64_encode($salt),
            'ops' => $ops,
            'mem' => $mem,
            'wrapped' => self::seal($vaultKey, self::derive($pin, $salt, $ops, $mem)),
        ])->save();
    }

    /** The vault key if the PIN is right, else null. */
    public static function open(VaultKey $row, string $pin): ?string
    {
        $key = self::derive($pin, (string) base64_decode($row->salt), $row->ops, $row->mem);

        return self::unseal($row->wrapped, $key);
    }

    // ── emergency access ──

    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /** A random 24-character code in groups of four (≈118 bits). Shown once; only a wrapped copy of the key is kept. */
    public static function newEmergencyCode(): string
    {
        $chars = '';
        for ($i = 0; $i < 24; $i++) {
            $chars .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        }

        return implode('-', str_split($chars, 4));
    }

    /** Case, dashes and spaces don't matter when typing the code. */
    public static function normalizeCode(string $code): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($code));
    }

    /** Sets (or replaces) the family's emergency slot and returns the code to hand to the trusted parent. */
    public static function setEmergency(int $ownerId, int $granteeId, int $waitDays, string $vaultKey): string
    {
        $code = self::newEmergencyCode();
        $salt = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
        $ops = (int) config('vault.ops');
        $mem = (int) config('vault.mem');

        $row = VaultEmergency::where('user_id', $ownerId)->first() ?? new VaultEmergency;
        $row->forceFill([
            'user_id' => $ownerId,
            'grantee_user_id' => $granteeId,
            'wait_days' => $waitDays,
            'salt' => base64_encode($salt),
            'ops' => $ops,
            'mem' => $mem,
            'wrapped' => self::seal($vaultKey, self::derive(self::normalizeCode($code), $salt, $ops, $mem)),
            'requested_at' => null,
            'available_at' => null,
        ])->save();

        return $code;
    }

    /** The vault key if the emergency code is right, else null. */
    public static function openEmergency(VaultEmergency $row, string $code): ?string
    {
        $key = self::derive(self::normalizeCode($code), (string) base64_decode($row->salt), $row->ops, $row->mem);

        return self::unseal($row->wrapped, $key);
    }

    // ── session ──

    public static function unlock(Request $request, User $user, string $pin): bool
    {
        $limiter = "vault-pin:{$user->id}";
        if (RateLimiter::tooManyAttempts($limiter, self::MAX_ATTEMPTS)) {
            throw new RuntimeException((string) RateLimiter::availableIn($limiter));
        }
        $row = VaultKey::where('user_id', $user->familyOwnerId())->where('member_user_id', $user->id)->first();
        $key = $row ? self::open($row, $pin) : null;
        if ($key === null) {
            RateLimiter::hit($limiter, self::LOCKOUT_SECONDS);

            return false;
        }
        RateLimiter::clear($limiter);
        $request->session()->put('vault', ['k' => Crypt::encryptString(base64_encode($key)), 'at' => now()->timestamp]);

        return true;
    }

    /** The unlocked vault key, or null when locked or idle too long. Touching it keeps the vault open. */
    public static function key(Request $request): ?string
    {
        $s = $request->session()->get('vault');
        if (! is_array($s) || now()->timestamp - (int) ($s['at'] ?? 0) > config('vault.idle_minutes') * 60) {
            $request->session()->forget('vault');

            return null;
        }
        $request->session()->put('vault.at', now()->timestamp);

        return (string) base64_decode(Crypt::decryptString($s['k']));
    }

    public static function lock(Request $request): void
    {
        $request->session()->forget('vault');
    }

    // ── items ──

    /** @param array<string, mixed> $data */
    public static function sealItem(string $vaultKey, array $data): string
    {
        return self::seal((string) json_encode($data), $vaultKey);
    }

    /** @return array<string, mixed>|null */
    public static function openItem(string $vaultKey, VaultItem $item): ?array
    {
        $json = self::unseal($item->payload, $vaultKey);

        return $json === null ? null : (array) json_decode($json, true);
    }

    // ── primitives ──

    private static function derive(string $pin, string $salt, int $ops, int $mem): string
    {
        return sodium_crypto_pwhash(SODIUM_CRYPTO_SECRETBOX_KEYBYTES, $pin, $salt, $ops, $mem, SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
    }

    private static function seal(string $plain, string $key): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce.sodium_crypto_secretbox($plain, $nonce, $key));
    }

    private static function unseal(string $blob, string $key): ?string
    {
        $raw = base64_decode($blob, true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $plain = sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $key,
        );

        return $plain === false ? null : $plain;
    }
}
