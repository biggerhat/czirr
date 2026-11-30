<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Conservative response headers plus a nonce-based Content-Security-Policy
 * (mode in config/security.php: report-only by default).
 *
 * Scripts: only our own bundles and nonce-tagged inline scripts. Styles allow
 * inline (Vue :style bindings, the theme <style>). Images allow any https host
 * because recipes import arbitrary image URLs. connect-src allows Backblaze for
 * the browser's direct presigned uploads, and the Reverb websocket if enabled.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $csp = config('security.csp');
        if ($csp !== 'off') {
            Vite::useCspNonce(); // tags Vite's script/style/preload elements and feeds the blade nonce
        }

        $response = $next($request);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
        ];

        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        if ($csp !== 'off' && ! $response instanceof BinaryFileResponse && ! $response instanceof StreamedResponse) {
            $headers[$csp === 'enforce' ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only'] = $this->policy();
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }

    private function policy(): string
    {
        $nonce = Vite::cspNonce();
        $b2 = parse_url((string) config('filesystems.disks.b2.endpoint'), PHP_URL_HOST) ?: 'backblazeb2.com';
        $b2Origins = "https://{$b2} https://*.backblazeb2.com";

        $connect = ["'self'", $b2Origins, config('security.csp_extra_connect')];
        if (config('broadcasting.default') === 'reverb') {
            $host = config('broadcasting.connections.reverb.options.host') ?: '';
            if ($host !== '') {
                $connect[] = "wss://{$host} ws://{$host}:*";
            }
        }
        if (app()->environment('local')) {
            $connect[] = 'ws://localhost:* ws://127.0.0.1:* http://localhost:*';
        }

        $script = ["'self'", "'nonce-{$nonce}'", config('security.csp_extra_script')];
        if (app()->environment('local')) {
            $script[] = 'http://localhost:*';
        }

        $directives = [
            "default-src 'self'",
            'script-src '.implode(' ', array_filter($script)),
            "style-src 'self' 'unsafe-inline' https://fonts.bunny.net".(app()->environment('local') ? ' http://localhost:*' : ''),
            "font-src 'self' https://fonts.bunny.net data:",
            "img-src 'self' data: blob: https:",
            "media-src 'self' blob: https:",
            'connect-src '.implode(' ', array_filter($connect)),
            "worker-src 'self' blob:",
            "manifest-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
            'report-uri /csp-report',
        ];

        return implode('; ', $directives);
    }
}
