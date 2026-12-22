<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Barcode → product name via Open Food Facts (free, no key). Only a fixed host is called and only the digits
 * of the barcode leave the server, so there is no SSRF surface and nothing about the family is sent.
 */
class ProductLookup
{
    private const URL = 'https://world.openfoodfacts.org/api/v2/product/';

    public static function validCode(string $code): bool
    {
        return (bool) preg_match('/^\d{8,14}$/', $code);
    }

    /**
     * @return array{barcode: string, name: string, generic: ?string, brand: ?string, quantity: ?string}|null null = not in the database
     *
     * @throws RuntimeException when Open Food Facts could not be reached (slow or down): not the same as "unknown"
     */
    public function find(string $code): ?array
    {
        if (! self::validCode($code)) {
            return null;
        }

        $hit = Cache::get("product:{$code}");
        if ($hit !== null) {
            return $hit ?: null; // false = remembered miss
        }

        try {
            $r = Http::timeout(8)->acceptJson()->withUserAgent('FamilyApp/1.0')
                ->get(self::URL.$code.'.json', ['fields' => 'product_name,generic_name,brands,quantity']);
        } catch (Throwable) {
            throw new RuntimeException('Open Food Facts is unreachable.'); // a network blip is not cached
        }

        // Open Food Facts answers 404 (or 200 with status 0) for an unknown barcode; anything else is an outage
        // and must not be remembered as "no such product".
        if (! $r->successful() && $r->status() !== 404) {
            throw new RuntimeException('Open Food Facts is unavailable.');
        }

        $p = $r->successful() && $r->json('status') === 1 ? (array) $r->json('product') : null;
        $name = trim((string) ($p['product_name'] ?? ''));
        if (! $p || $name === '') {
            Cache::put("product:{$code}", false, now()->addHour());

            return null;
        }

        $found = [
            'barcode' => $code,
            'name' => mb_substr($name, 0, 100),
            'generic' => filled($p['generic_name'] ?? null) ? mb_substr(trim((string) $p['generic_name']), 0, 100) : null,
            // Brands are a comma list ("Jif,Smucker"); the first is the one on the label.
            'brand' => filled($p['brands'] ?? null) ? mb_substr(trim(explode(',', (string) $p['brands'])[0]), 0, 60) : null,
            'quantity' => filled($p['quantity'] ?? null) ? mb_substr(trim((string) $p['quantity']), 0, 30) : null,
        ];
        Cache::put("product:{$code}", $found, now()->addDays(7));

        return $found;
    }
}
