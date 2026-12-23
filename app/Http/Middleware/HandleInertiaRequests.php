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
            // The newest release id: the sidebar shows a dot until this person has opened What's new.
            'latestRelease' => config('changelog.0.id'),
            // Receipt / flyer scanning is offered only when a Claude API key is configured.
            'scanEnabled' => filled(config('services.anthropic.key')),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'familyRole' => fn () => $user?->myFamilyMember()?->role?->value,
            'permissions' => fn () => $user
                ? $user->getAllPermissions()->pluck('name')->toArray()
                : [],
            // Kid mode: accounts holding the "child" role get a trimmed-down navigation
            // (My Day, Rewards, Games, Gallery, Calendar). Presentation only — permissions are unchanged.
            // A parent switches a teen back to the full app by giving them another role.
            'kidMode' => fn () => $user ? $user->hasRole('child') : false,
            'navPrefs' => fn () => \App\Support\NavPrefs::for($user),
            // Pages the whole family chose to hide from the menus (presentation only).
            'hiddenNav' => fn () => \App\Support\FamilyMenu::hidden($user),
            'userRole' => fn () => $user
                ? $user->getRoleNames()->first()
                : null,
        ];
    }
}
