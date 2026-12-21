<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Manage your own API tokens (Settings → Integrations). A token can only do what you can. */
class ApiTokenController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('settings/Integrations', [
            'tokens' => $request->user()->apiTokens()->latest()->get()->map(fn (ApiToken $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'abilities' => $t->abilities,
                'last_used_at' => $t->last_used_at?->toIso8601String(),
                'expires_at' => $t->expires_at?->toIso8601String(),
                'expired' => $t->isExpired(),
            ]),
            'abilities' => collect(ApiToken::ABILITIES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'baseUrl' => rtrim(url('/api/v1'), '/'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => ['string', Rule::in(array_keys(ApiToken::ABILITIES))],
            'expires_in_days' => ['nullable', 'integer', Rule::in([30, 90, 365])],
        ]);

        if ($user->apiTokens()->count() >= ApiToken::MAX_PER_USER) {
            return response()->json(['message' => 'You can have at most '.ApiToken::MAX_PER_USER.' tokens. Revoke one you no longer use.'], 422);
        }

        [$token, $plain] = ApiToken::issue(
            $user,
            $data['name'],
            array_values(array_unique($data['abilities'])),
            isset($data['expires_in_days']) ? now()->addDays($data['expires_in_days']) : null,
        );

        // The plain token is returned exactly once; only its hash is stored.
        return response()->json(['id' => $token->id, 'token' => $plain], 201);
    }

    public function destroy(Request $request, ApiToken $apiToken): JsonResponse
    {
        abort_unless($apiToken->user_id === $request->user()->id, 404);
        $apiToken->delete();

        return response()->json(null, 204);
    }
}
