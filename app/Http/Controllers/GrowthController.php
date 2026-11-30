<?php

namespace App\Http\Controllers;

use App\Models\FamilyMember;
use App\Models\GrowthMeasurement;
use App\Services\GrowthReference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class GrowthController extends Controller
{
    public function __construct(private GrowthReference $reference) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();

        $members = FamilyMember::where('user_id', $ownerId)->orderBy('name')->get();

        $selected = $members->firstWhere('id', (int) $request->query('member'))
            ?? $members->firstWhere('linked_user_id', $user->id)
            ?? $members->first();

        $measurements = [];
        $curves = null;
        $ageMonths = null;

        if ($selected) {
            $ready = $selected->birthdate && $selected->sex;
            $ageMonths = $selected->birthdate
                ? GrowthReference::ageMonths($selected->birthdate, $user->localNow())
                : null;

            $measurements = GrowthMeasurement::where('user_id', $ownerId)
                ->where('family_member_id', $selected->id)
                ->orderBy('measured_on')->orderBy('id')
                ->get()
                ->map(fn (GrowthMeasurement $m) => $this->present($m, $selected))
                ->all();

            if ($ready) {
                $curves = [];
                foreach (GrowthReference::METRICS as $metric) {
                    $curves[$metric] = $this->reference->curve($metric, (string) $selected->sex);
                }
            }
        }

        return Inertia::render('growth/Index', [
            'members' => $members->map(fn (FamilyMember $m) => [
                'id' => $m->id,
                'name' => $m->display_name,
                'color' => $m->color,
                'avatar_url' => $m->avatar_url,
                'birthdate' => $m->birthdate?->toDateString(),
                'sex' => $m->sex,
            ])->values(),
            'selectedId' => $selected?->id,
            'ageMonths' => $ageMonths !== null ? round($ageMonths, 2) : null,
            'measurements' => $measurements,
            'curves' => $curves,
            'maxReferenceMonths' => GrowthReference::MAX_AGE_MONTHS,
            'can' => [
                'create' => $user->can('growth.create'),
                'edit' => $user->can('growth.edit'),
                'delete' => $user->can('growth.delete'),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $owner = $user->familyOwner();
        $member = $this->member($request, $request->input('family_member_id'));

        $data = $this->validated($request, $member);
        $measurement = $owner->growthMeasurements()->create([...$data, 'family_member_id' => $member->id]);

        return response()->json($this->present($measurement, $member), 201);
    }

    public function update(Request $request, GrowthMeasurement $measurement): JsonResponse
    {
        abort_unless($measurement->user_id === $request->user()->familyOwnerId(), 403);
        $member = $measurement->familyMember;

        $measurement->update($this->validated($request, $member));

        return response()->json($this->present($measurement->refresh(), $member));
    }

    public function destroy(Request $request, GrowthMeasurement $measurement): JsonResponse
    {
        abort_unless($measurement->user_id === $request->user()->familyOwnerId(), 403);
        $measurement->delete();

        return response()->json(null, 204);
    }

    /** Birth date and sex drive the percentile curves, so they are edited from here. */
    public function profile(Request $request, FamilyMember $familyMember): JsonResponse
    {
        abort_unless($familyMember->user_id === $request->user()->familyOwnerId(), 403);

        $data = $request->validate([
            'birthdate' => ['nullable', 'date', 'after:1900-01-01', 'before_or_equal:'.$request->user()->localNow()->toDateString()],
            'sex' => ['nullable', Rule::in(['male', 'female'])],
        ]);
        $familyMember->update($data);
        $familyMember->syncBirthdayEvent();

        return response()->json(['birthdate' => $familyMember->birthdate?->toDateString(), 'sex' => $familyMember->sex]);
    }

    private function member(Request $request, mixed $id): FamilyMember
    {
        $member = FamilyMember::where('user_id', $request->user()->familyOwnerId())->find((int) $id);
        if (! $member) {
            abort(422, 'Pick a family member.');
        }

        return $member;
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, FamilyMember $member): array
    {
        $today = $request->user()->localNow()->toDateString();

        $rules = [
            'measured_on' => ['required', 'date', 'before_or_equal:'.$today],
            'height_cm' => ['nullable', 'numeric', 'between:20,260', 'required_without_all:weight_kg,head_cm'],
            'weight_kg' => ['nullable', 'numeric', 'between:0.5,400'],
            'head_cm' => ['nullable', 'numeric', 'between:20,70'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
        if ($member->birthdate) {
            $rules['measured_on'][] = 'after_or_equal:'.$member->birthdate->toDateString();
        }

        return $request->validate($rules);
    }

    /** @return array<string, mixed> */
    private function present(GrowthMeasurement $m, FamilyMember $member): array
    {
        $height = $m->height_cm !== null ? (float) $m->height_cm : null;
        $weight = $m->weight_kg !== null ? (float) $m->weight_kg : null;
        $head = $m->head_cm !== null ? (float) $m->head_cm : null;
        $bmi = $height && $weight ? round($weight / (($height / 100) ** 2), 1) : null;

        $age = $member->birthdate ? GrowthReference::ageMonths($member->birthdate, $m->measured_on) : null;
        $ref = [];
        if ($age !== null && $member->sex) {
            foreach (['height' => $height, 'weight' => $weight, 'bmi' => $bmi, 'head' => $head] as $metric => $value) {
                $cmp = $value !== null ? $this->reference->compare($metric, $member->sex, $age, $value) : null;
                if ($cmp) {
                    $ref[$metric] = $cmp;
                }
            }
        }

        return [
            'id' => $m->id,
            'family_member_id' => $m->family_member_id,
            'measured_on' => $m->measured_on->toDateString(),
            'height_cm' => $height,
            'weight_kg' => $weight,
            'head_cm' => $head,
            'bmi' => $bmi,
            'notes' => $m->notes,
            'age_months' => $age !== null ? round($age, 2) : null,
            'ref' => (object) $ref,
        ];
    }
}
