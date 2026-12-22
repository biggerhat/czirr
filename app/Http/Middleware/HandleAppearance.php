<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class HandleAppearance
{
    public const ACCENTS = ['clay', 'blue', 'indigo', 'violet', 'rose', 'orange', 'green', 'teal', 'graphite'];

    public const DEFAULT_ACCENT = 'clay';

    public const TEXT_SIZES = ['default', 'large', 'xlarge'];

    public const MOTION = ['system', 'reduced'];

    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        View::share('appearance', $request->cookie('appearance') ?? 'system');

        // Accent colour theme (see resources/css/app.css). Only known keys reach the page.
        // The signed-in person's saved choice wins (so it follows them across devices);
        // otherwise this device's cookie; otherwise the default.
        $accent = $request->user()?->accent ?: $request->cookie('accent');
        View::share('accent', in_array($accent, self::ACCENTS, true) ? $accent : self::DEFAULT_ACCENT);

        // Accessibility display preferences (see resources/css/app.css).
        $text = $request->cookie('textsize');
        View::share('textSize', in_array($text, self::TEXT_SIZES, true) ? $text : 'default');
        $motion = $request->cookie('motion');
        View::share('motion', in_array($motion, self::MOTION, true) ? $motion : 'system');

        return $next($request);
    }
}
