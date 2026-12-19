<?php

namespace App\Http\Controllers;

use App\Models\Pet;
use App\Models\PetLog;
use App\Models\PetMedication;
use App\Models\PetRecord;
use App\Models\PetWeight;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Everything that hangs off a pet: file records (vet/vaccines/costs), medications + dose log, quick activity logs,
 * weights. Every row is checked against the viewer's family owner, never trusted from the URL alone.
 */
class PetCareController extends Controller
{
    // ── records ─────────────────────────────────────────────────────────────────────────────

    public function storeRecord(Request $request, Pet $pet): JsonResponse
    {
        $this->owns($request, $pet);
        $record = $pet->records()->make($this->recordData($request));
        $record->user_id = $pet->user_id;
        $record->save();

        return response()->json(['id' => $record->id], 201);
    }

    public function updateRecord(Request $request, PetRecord $record): JsonResponse
    {
        $this->owns($request, $record);
        $record->update($this->recordData($request));

        return response()->json(['id' => $record->id]);
    }

    public function destroyRecord(Request $request, PetRecord $record): JsonResponse
    {
        $this->owns($request, $record);
        $record->delete();

        return response()->json(null, 204);
    }

    /** @return array<string, mixed> */
    private function recordData(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(PetRecord::KINDS)],
            'title' => ['required', 'string', 'max:160'],
            'occurred_on' => ['required', 'date'],
            'next_due_on' => ['nullable', 'date', 'after:occurred_on'],
            'provider' => ['nullable', 'string', 'max:120'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $data['cost_cents'] = isset($data['cost']) ? (int) round($data['cost'] * 100) : null;
        unset($data['cost']);

        return $data;
    }

    // ── medications ─────────────────────────────────────────────────────────────────────────

    public function storeMedication(Request $request, Pet $pet): JsonResponse
    {
        $this->owns($request, $pet);
        $med = $pet->medications()->make($this->medData($request));
        $med->user_id = $pet->user_id;
        $med->save();

        return response()->json(['id' => $med->id], 201);
    }

    public function updateMedication(Request $request, PetMedication $medication): JsonResponse
    {
        $this->owns($request, $medication);
        $medication->update($this->medData($request));

        return response()->json(['id' => $medication->id]);
    }

    public function destroyMedication(Request $request, PetMedication $medication): JsonResponse
    {
        $this->owns($request, $medication);
        $medication->delete();

        return response()->json(null, 204);
    }

    /** Mark a scheduled dose as given, or un-mark it. Idempotent so two people tapping at once is fine. */
    public function dose(Request $request, PetMedication $medication): JsonResponse
    {
        $this->owns($request, $medication);
        $user = $request->user();
        $today = $user->localNow()->toDateString();
        $data = $request->validate(['time' => ['required', Rule::in($medication->times)], 'given' => ['required', 'boolean']]);

        $existing = $medication->doses()->whereDate('scheduled_on', $today)->where('time', $data['time'])->first();

        if ($data['given'] && ! $existing) {
            $dose = $medication->doses()->make(['scheduled_on' => $today, 'time' => $data['time'], 'given_at' => now()]);
            $dose->user_id = $medication->user_id;
            $dose->given_by = $user->id;
            try {
                $dose->save();
            } catch (UniqueConstraintViolationException) {
                // Someone logged it a split second ago — the outcome we wanted.
            }
        } elseif (! $data['given'] && $existing) {
            $existing->delete();
        }

        return response()->json(['given' => $data['given']]);
    }

    /** @return array<string, mixed> */
    private function medData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'dose' => ['nullable', 'string', 'max:120'],
            'times' => ['required', 'array', 'min:1', 'max:6'],
            'times.*' => ['required', 'date_format:H:i', 'distinct'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ]);
        sort($data['times']);

        return $data;
    }

    // ── activity log ────────────────────────────────────────────────────────────────────────

    public function storeLog(Request $request, Pet $pet): JsonResponse
    {
        $this->owns($request, $pet);
        $data = $request->validate([
            'kind' => ['required', Rule::in(PetLog::KINDS)],
            'logged_at' => ['nullable', 'date', 'before_or_equal:now'],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'notes' => ['nullable', 'string', 'max:300'],
        ]);
        $data['logged_at'] = isset($data['logged_at']) ? \Illuminate\Support\Carbon::parse($data['logged_at'])->utc() : now();

        $log = $pet->logs()->make($data);
        $log->user_id = $pet->user_id;
        $log->logged_by = $request->user()->id;
        $log->save();

        return response()->json(['id' => $log->id], 201);
    }

    public function destroyLog(Request $request, PetLog $log): JsonResponse
    {
        $this->owns($request, $log);
        $log->delete();

        return response()->json(null, 204);
    }

    // ── weights ─────────────────────────────────────────────────────────────────────────────

    /** One weigh-in per day: logging again the same day replaces it. */
    public function storeWeight(Request $request, Pet $pet): JsonResponse
    {
        $this->owns($request, $pet);
        $data = $request->validate([
            'measured_on' => ['required', 'date', 'before_or_equal:today'],
            'weight_kg' => ['required', 'numeric', 'min:0.01', 'max:2000'],
        ]);

        $weight = $pet->weights()->whereDate('measured_on', $data['measured_on'])->first() ?? $pet->weights()->make();
        $weight->fill($data);
        $weight->user_id = $pet->user_id;
        $weight->save();

        return response()->json(['id' => $weight->id], 201);
    }

    public function destroyWeight(Request $request, PetWeight $weight): JsonResponse
    {
        $this->owns($request, $weight);
        $weight->delete();

        return response()->json(null, 204);
    }

    private function owns(Request $request, \Illuminate\Database\Eloquent\Model $model): void
    {
        abort_unless($model->getAttribute('user_id') === $request->user()->familyOwnerId(), 403);
    }
}
