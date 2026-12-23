<?php

namespace App\Http\Controllers;

use App\Models\FamilyGoal;
use App\Services\FamilyGoalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Parents set a shared target; everyone sees the progress bar (Rewards page, wall display). */
class FamilyGoalController extends Controller
{
    public function store(Request $request, FamilyGoalService $goals): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'target_points' => ['required', 'integer', 'min:1', 'max:1000000'],
            'reward' => ['nullable', 'string', 'max:200'],
        ]);

        $user = $request->user();
        $goal = new FamilyGoal([...$data, 'starts_on' => $user->localNow()->toDateString()]);
        $goal->user_id = $user->familyOwnerId();
        $goal->save();

        return response()->json($goals->present($goal->user_id, $goal), 201);
    }

    public function destroy(Request $request, FamilyGoal $familyGoal): JsonResponse
    {
        abort_unless($familyGoal->user_id === $request->user()->familyOwnerId(), 403);
        $familyGoal->delete();

        return response()->json(null, 204);
    }
}
