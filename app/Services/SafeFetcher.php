<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * Fetches user-supplied URLs (recipe pages, calendar feeds), so it guards against SSRF: http(s) on
 * standard ports only, every hop's host must resolve to public IPs, the connection is pinned to the
 * validated IP, and redirects are followed manually. Keep these guards intact.
 */
class SafeFetcher
{
    protected const MAX_BYTES = 2_000_000;

    protected const MAX_REDIRECTS = 3;

    /** A calendar feed: up to 5 MB of text/calendar. */
    public function fetchFeed(string $url): string
    {
        return $this->fetch($url, 'text/calendar, text/plain, */*', 'Mozilla/5.0 (compatible; FamilyCalendarSync/1.0)', 5_000_000);
    }

    protected function fetch(string $url, string $accept = '*/*', string $userAgent = 'Mozilla/5.0 (compatible; FamilyApp/1.0)', int $maxBytes = self::MAX_BYTES): string
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            [$host, $port, $ip] = $this->validate($url);

            $response = Http::timeout(8)
                ->withHeaders(['User-Agent' => $userAgent, 'Accept' => $accept])
                ->withOptions([
                    'allow_redirects' => false,
                    'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"]],
                ])
                ->get($url);

            if ($response->redirect()) {
                $location = $response->header('Location');
                $url = $this->absolutize($url, $location);

                continue;
            }

            if (! $response->successful()) {
                throw new InvalidArgumentException('Could not load that page.');
            }

            return substr($response->body(), 0, $maxBytes);
        }

        throw new InvalidArgumentException('Too many redirects.');
    }

    /** @return array{0: string, 1: int, 2: string} host, port, resolved public IP */
    protected function validate(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? '';

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('Enter a valid http(s) link.');
        }

        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        if (! in_array($port, [80, 443], true)) {
            throw new InvalidArgumentException('That port is not allowed.');
        }

        $ips = $this->resolve($host);
        if ($ips === []) {
            throw new InvalidArgumentException('Could not resolve that address.');
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new InvalidArgumentException('That address is not allowed.');
            }
        }

        return [$host, $port, $ips[0]];
    }

    /** @return list<string> */
    protected function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        return array_values(array_filter(gethostbynamel($host) ?: []));
    }

    protected function absolutize(string $base, string $location): string
    {
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }
        $p = parse_url($base);
        $origin = "{$p['scheme']}://{$p['host']}".(isset($p['port']) ? ":{$p['port']}" : '');

        return str_starts_with($location, '/') ? $origin.$location : $origin.'/'.$location;
    }
}
