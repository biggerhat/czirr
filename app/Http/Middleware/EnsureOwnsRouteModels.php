<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Defence in depth for the multi-family model: every family-owned model (anything with a `user_id`
 * column) bound from the URL must belong to the viewer's family owner, otherwise 403.
 *
 * Controllers still check ownership themselves (some also gate by visibility or permission), but a
 * forgotten check on a new route can no longer expose another family's data. Route-bound models with no
 * `user_id` attribute (users, roles, public-share tokens…) are left to their own controllers.
 */
class EnsureOwnsRouteModels
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $request->route()) {
            $ownerId = $user->familyOwnerId();

            foreach ($request->route()->parameters() as $parameter) {
                if ($parameter instanceof Model && array_key_exists('user_id', $parameter->getAttributes())
                    && (int) $parameter->getAttribute('user_id') !== $ownerId) {
                    // Models that opt in answer 404, so another family can't even confirm an id exists.
                    abort(defined($parameter::class.'::NOT_FOUND_ACROSS_FAMILIES') ? 404 : 403);
                }
            }
        }

        return $next($request);
    }
}
