<?php

namespace App\Http\Controllers;

use App\Models\FamilyMember;
use App\Support\PrivatePhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Optional profile photos for family members. Parents (family.edit) can set anyone's; a person can set their own. */
class FamilyAvatarController extends Controller
{
    public function store(Request $request, FamilyMember $familyMember): JsonResponse
    {
        $this->authorizeChange($request, $familyMember);
        $request->validate(['photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096']]);

        $old = $familyMember->avatar_path;
        $familyMember->avatar_path = PrivatePhoto::store($request->file('photo'), 'avatars/'.$familyMember->user_id);
        $familyMember->save();
        PrivatePhoto::delete($old);

        return response()->json(['avatar_url' => $familyMember->fresh()->avatar_url], 201);
    }

    public function show(Request $request, FamilyMember $familyMember): StreamedResponse
    {
        abort_unless($familyMember->user_id === $request->user()->familyOwnerId(), 403);

        return PrivatePhoto::response($familyMember->avatar_path);
    }

    public function destroy(Request $request, FamilyMember $familyMember): JsonResponse
    {
        $this->authorizeChange($request, $familyMember);
        PrivatePhoto::delete($familyMember->avatar_path);
        $familyMember->avatar_path = null;
        $familyMember->save();

        return response()->json(null, 204);
    }

    private function authorizeChange(Request $request, FamilyMember $member): void
    {
        $user = $request->user();
        abort_unless($member->user_id === $user->familyOwnerId(), 403);
        abort_unless($user->can('family.edit') || $member->linked_user_id === $user->id, 403);
    }
}
