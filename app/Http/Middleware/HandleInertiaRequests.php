<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
            ],
            'flash' => fn () => [
                'status' => $request->session()->get('status'),
                'error' => $request->session()->get('error'),
            ],
            'realtime' => fn () => $user && \App\Support\FamilyRealtime::enabled()
                ? ['familyId' => $user->familyOwnerId()]
                : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'familyRole' => fn () => $user
                ? ($user->linkedFamilyMember()?->role?->value
                    ?? \App\Models\FamilyMember::where('user_id', $user->id)->where('linked_user_id', $user->id)->first()?->role?->value)
                : null,
            'permissions' => fn () => $user
                ? $user->getAllPermissions()->pluck('name')->toArray()
                : [],
            // Kid mode: accounts holding the "child" role get a trimmed-down navigation
            // (My Day, Rewards, Games, Gallery, Calendar). Presentation only — permissions are unchanged.
            // A parent switches a teen back to the full app by giving them another role.
            'kidMode' => fn () => $user ? $user->hasRole('child') : false,
            'userRole' => fn () => $user
                ? $user->getRoleNames()->first()
                : null,
        ];
    }
}
