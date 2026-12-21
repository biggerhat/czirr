<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Models\FamilyMember;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer-token auth for /api/v1: `Authorization: Bearer czt_…`. The request then runs as the token's owner,
 * so that person's permissions and family scoping apply exactly as in the app; the token only narrows them
 * to its abilities. Usage: `api.token:lists:add`.
 */
class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $plain = $request->bearerToken();
        $token = $plain && str_starts_with($plain, ApiToken::PREFIX)
            ? ApiToken::with('user')->where('token_hash', ApiToken::hash($plain))->first()
            : null;

        if (! $token || $token->isExpired() || ! $token->user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if (! $token->can($ability)) {
            return response()->json(['message' => "This token is not allowed to do that ({$ability})."], 403);
        }

        $user = $token->user;
        // Same rule as the web app's `family` middleware: someone who isn't in a family has nothing to act on.
        if (! $user->familyMembers()->exists() && ! FamilyMember::where('linked_user_id', $user->id)->exists()) {
            return response()->json(['message' => 'This account is not part of a family.'], 403);
        }

        // Touch at most every 5 minutes so a chatty device doesn't write on every call.
        if (! $token->last_used_at || $token->last_used_at->lt(now()->subMinutes(5))) {
            $token->forceFill(['last_used_at' => now()])->save();
        }

        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
