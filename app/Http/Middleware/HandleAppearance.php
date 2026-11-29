<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class HandleAppearance
{
    public const ACCENTS = ['blue', 'indigo', 'violet', 'rose', 'orange', 'green', 'teal', 'graphite'];

    public const DEFAULT_ACCENT = 'blue';

    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        View::share('appearance', $request->cookie('appearance') ?? 'system');

        // Accent colour theme (see resources/css/app.css). Only known keys reach the page.
        $accent = $request->cookie('accent');
        View::share('accent', in_array($accent, self::ACCENTS, true) ? $accent : self::DEFAULT_ACCENT);

        return $next($request);
    }
}
