<?php

namespace App\Http\Controllers;

use App\Models\PersonalWeight;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A private weight log. Everything is scoped to the signed-in LOGIN (never the family owner), nothing else in the app
 * reads these rows, there is no goal, BMI, calorie or "target weight", and children's accounts don't get it.
 */
class PersonalWeightController extends Controller
{
    public function index(Request $request): Response
    {
        $this->guard($request);

        return Inertia::render('movement/Weight', [
            'today' => $request->user()->localNow()->toDateString(),
            'entries' => PersonalWeight::where('user_id', $request->user()->id)->orderByDesc('weighed_on')->limit(400)->get()
                ->map(fn (PersonalWeight $w) => ['id' => $w->id, 'on' => $w->weighed_on->toDateString(), 'kg' => round((float) $w->weight_kg, 2)])->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->guard($request);
        $user = $request->user();
        $data = $request->validate([
            'weighed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$user->localNow()->toDateString(), 'after_or_equal:'.$user->localNow()->subYears(5)->toDateString()],
            'weight_kg' => ['required', 'numeric', 'min:20', 'max:350'],
        ]);

        // One entry a day: weighing twice replaces the first.
        $w = PersonalWeight::where('user_id', $user->id)->whereCalendarDay('weighed_on', $data['weighed_on'])->first() ?? new PersonalWeight;
        $w->user_id = $user->id;
        $w->weighed_on = $data['weighed_on'];
        $w->weight_kg = (string) round((float) $data['weight_kg'], 2);
        $w->save();

        return response()->json(['id' => $w->id], 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->guard($request);
        PersonalWeight::where('user_id', $request->user()->id)->where('id', $id)->firstOrFail()->delete();

        return response()->json(null, 204);
    }

    private function guard(Request $request): void
    {
        abort_if($request->user()->hasRole('child'), 403, 'This log is for adult accounts.');
    }
}
