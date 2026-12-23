<?php

namespace App\Services;

use App\Models\GoogleCalendarConnection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Thin wrapper over the few Google endpoints we use. Only fixed Google hosts are called (no user-supplied
 * URLs), and only the calendar.events scope plus the sign-in email are requested.
 */
class GoogleCalendarClient
{
    private const AUTH = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN = 'https://oauth2.googleapis.com/token';

    private const API = 'https://www.googleapis.com/calendar/v3';

    public static function configured(): bool
    {
        return filled(config('services.google_calendar.client_id')) && filled(config('services.google_calendar.client_secret'));
    }

    public static function redirectUri(): string
    {
        return url('/calendar/google/callback');
    }

    public function authUrl(string $state): string
    {
        return self::AUTH.'?'.http_build_query([
            'client_id' => config('services.google_calendar.client_id'),
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email https://www.googleapis.com/auth/calendar.events',
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);
    }

    /** @return array{refresh_token: string, access_token: string, email: ?string} */
    public function exchange(string $code): array
    {
        $res = Http::asForm()->timeout(15)->post(self::TOKEN, [
            'code' => $code,
            'client_id' => config('services.google_calendar.client_id'),
            'client_secret' => config('services.google_calendar.client_secret'),
            'redirect_uri' => self::redirectUri(),
            'grant_type' => 'authorization_code',
        ]);
        if (! $res->ok() || ! $res->json('refresh_token')) {
            throw new RuntimeException('Google did not grant offline access. Try connecting again.');
        }

        $email = null;
        if ($payload = explode('.', (string) $res->json('id_token'))[1] ?? null) {
            $claims = json_decode((string) base64_decode(strtr($payload, '-_', '+/')), true);
            $email = is_array($claims) ? ($claims['email'] ?? null) : null;
        }

        return ['refresh_token' => $res->json('refresh_token'), 'access_token' => $res->json('access_token'), 'email' => $email];
    }

    public function accessToken(GoogleCalendarConnection $c): string
    {
        return Cache::remember("google:token:{$c->id}", 50 * 60, function () use ($c) {
            $res = Http::asForm()->timeout(15)->post(self::TOKEN, [
                'client_id' => config('services.google_calendar.client_id'),
                'client_secret' => config('services.google_calendar.client_secret'),
                'refresh_token' => $c->refresh_token,
                'grant_type' => 'refresh_token',
            ]);
            if (! $res->ok() || ! $res->json('access_token')) {
                throw new RuntimeException($res->json('error') === 'invalid_grant'
                    ? 'Google access was removed. Connect again.'
                    : 'Could not sign in to Google.');
            }

            return $res->json('access_token');
        });
    }

    public function forgetToken(GoogleCalendarConnection $c): void
    {
        Cache::forget("google:token:{$c->id}");
    }

    /** Revokes the grant (best effort) when the family disconnects. */
    public function revoke(GoogleCalendarConnection $c): void
    {
        try {
            Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/revoke', ['token' => $c->refresh_token]);
        } catch (\Throwable) {
        }
        $this->forgetToken($c);
    }

    /** @return array<string, mixed> */
    public function listEvents(GoogleCalendarConnection $c, array $query): array
    {
        return $this->send($c, 'get', '/calendars/'.rawurlencode($c->calendar_id).'/events', $query);
    }

    /** @return array<string, mixed> */
    public function insert(GoogleCalendarConnection $c, array $body): array
    {
        return $this->send($c, 'post', '/calendars/'.rawurlencode($c->calendar_id).'/events', [], $body);
    }

    /** @return array<string, mixed> */
    public function patch(GoogleCalendarConnection $c, string $id, array $body): array
    {
        return $this->send($c, 'patch', '/calendars/'.rawurlencode($c->calendar_id).'/events/'.rawurlencode($id), [], $body);
    }

    public function delete(GoogleCalendarConnection $c, string $id): void
    {
        $this->send($c, 'delete', '/calendars/'.rawurlencode($c->calendar_id).'/events/'.rawurlencode($id), [], null, [404, 410]);
    }

    /** @return array<string, mixed> */
    private function send(GoogleCalendarConnection $c, string $method, string $path, array $query = [], ?array $body = null, array $okStatuses = []): array
    {
        $res = Http::withToken($this->accessToken($c))->timeout(20)->acceptJson()
            ->send(strtoupper($method), self::API.$path, array_filter(['query' => $query ?: null, 'json' => $body]));

        if ($res->status() === 401) {
            // The cached token went stale; get a fresh one once.
            $this->forgetToken($c);
            $res = Http::withToken($this->accessToken($c))->timeout(20)->acceptJson()
                ->send(strtoupper($method), self::API.$path, array_filter(['query' => $query ?: null, 'json' => $body]));
        }
        if (in_array($res->status(), $okStatuses, true)) {
            return [];
        }
        if ($res->status() === 410) {
            throw new GoogleSyncExpired;
        }
        $res->throw();

        return $res->json() ?? [];
    }
}
