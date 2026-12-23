<?php

namespace App\Http\Middleware;

use App\Services\VaultService;
use Closure;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards sensitive file downloads. People who have set a vault PIN must have the vault unlocked (they are sent to
 * the unlock screen and brought back); everyone else is asked for their account password again.
 */
class RequireVaultPin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! VaultService::hasKey($user)) {
            return app(RequirePassword::class)->handle($request, $next);
        }
        if (VaultService::key($request) !== null) {
            return $next($request);
        }
        if ($request->expectsJson()) {
            abort(423, 'Unlock the vault first.');
        }
        $request->session()->put('vault_next', $request->fullUrl());

        return redirect()->route('vault.index');
    }
}
