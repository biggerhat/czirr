<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\FamilyMember;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        // Deleting the family owner cascades to everything the family has stored
        // (chores, recipes, events, budget...) and strands the other members.
        $othersLinked = FamilyMember::where('user_id', $user->id)
            ->whereNotNull('linked_user_id')
            ->where('linked_user_id', '!=', $user->id)
            ->exists();

        if ($othersLinked) {
            throw ValidationException::withMessages([
                'password' => 'Your family still has other members with accounts. Remove them first (Family page) — and download an export of your data — before deleting your account.',
            ]);
        }

        // The database cascade can't reach files stored on the gallery disk.
        app(\App\Services\GalleryStorage::class)->purge($user->id);

        Auth::logout();

        $user->notifications()->delete();
        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/dashboard');
    }
}
