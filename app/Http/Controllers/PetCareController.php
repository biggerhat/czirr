<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\Pet;
use App\Models\PetDocument;
use App\Models\PetLog;
use App\Models\PetMedication;
use App\Models\PetRecord;
use App\Models\PetWeight;
use App\Support\PrivatePhoto;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
        $data = $this->recordData($request);
        $category = $data['budget_category_id'];
        unset($data['budget_category_id']);

        $record = $pet->records()->make($data);
        $record->user_id = $pet->user_id;
        $record->save();
        $this->bookExpense($request, $record, $category);

        return response()->json(['id' => $record->id], 201);
    }

    public function updateRecord(Request $request, PetRecord $record): JsonResponse
    {
        $this->owns($request, $record);
        $data = $this->recordData($request);
        $category = $data['budget_category_id'];
        unset($data['budget_category_id']);
        $record->update($data);
        // Keep an already-booked expense in step with the cost; never create one on edit.
        if ($record->expense_id && ($expense = Expense::find($record->expense_id)) && $expense->user_id === $record->user_id) {
            if ($record->cost_cents === null) {
                $expense->delete();
            } else {
                $expense->update(['amount' => $record->cost_cents / 100, 'date' => $record->occurred_on->toDateString()]);
            }
        }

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
            // Optional: also book the cost as a budget expense (needs budgeting.create).
            'budget_category_id' => ['nullable', Rule::exists('budget_categories', 'id')->where('user_id', $request->user()->familyOwnerId())],
        ]);
        $data['budget_category_id'] ??= null;
        $data['cost_cents'] = isset($data['cost']) ? (int) round($data['cost'] * 100) : null;
        unset($data['cost']);

        return $data;
    }

    private function bookExpense(Request $request, PetRecord $record, ?int $categoryId): void
    {
        if (! $categoryId || ! $record->cost_cents || ! $request->user()->can('budgeting.create')) {
            return;
        }
        /** @var Expense $expense */
        $expense = $request->user()->familyOwner()->expenses()->create([
            'budget_category_id' => $categoryId,
            'name' => "{$record->pet->name}: {$record->title}",
            'amount' => $record->cost_cents / 100,
            'date' => $record->occurred_on->toDateString(),
        ]);
        $record->forceFill(['expense_id' => $expense->id])->saveQuietly();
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

        $existing = $medication->doses()->whereCalendarDay('scheduled_on', $today)->where('time', $data['time'])->first();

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

        $weight = $pet->weights()->whereCalendarDay('measured_on', $data['measured_on'])->first() ?? $pet->weights()->make();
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

    // ── documents ───────────────────────────────────────────────────────────────────────────

    public function storeDocument(Request $request, Pet $pet): JsonResponse
    {
        $this->owns($request, $pet);
        $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
            'title' => ['nullable', 'string', 'max:160'],
        ]);
        $file = $request->file('file');

        $doc = $pet->documents()->make([
            'title' => $request->input('title') ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
            'mime' => $file->getMimeType(),
            'size' => $file->getSize(),
        ]);
        $doc->user_id = $pet->user_id;
        $doc->path = PrivatePhoto::store($file, 'pet-documents/'.$pet->user_id);
        $doc->save();

        return response()->json(['id' => $doc->id], 201);
    }

    public function showDocument(Request $request, PetDocument $document): StreamedResponse
    {
        $this->owns($request, $document);

        return PrivatePhoto::response($document->path);
    }

    public function destroyDocument(Request $request, PetDocument $document): JsonResponse
    {
        $this->owns($request, $document);
        $document->delete();

        return response()->json(null, 204);
    }

    // ── chores ──────────────────────────────────────────────────────────────────────────────

    /** Create a plain chore ("Walk Biscuit") ready to be assigned on the Chores page. */
    public function createChore(Request $request, Pet $pet): JsonResponse
    {
        $this->owns($request, $pet);
        $data = $request->validate([
            'task' => ['required', Rule::in(['feed', 'walk', 'litter', 'water', 'groom'])],
            'points' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);
        $name = ['feed' => 'Feed', 'walk' => 'Walk', 'litter' => 'Clean the litter for', 'water' => 'Fresh water for', 'groom' => 'Brush'][$data['task']]." {$pet->name}";

        /** @var \App\Models\Chore $chore */
        $chore = $request->user()->familyOwner()->chores()->create(['name' => $name, 'points' => $data['points'] ?? 1, 'is_active' => true]);

        return response()->json(['id' => $chore->id, 'name' => $chore->name], 201);
    }

    private function owns(Request $request, \Illuminate\Database\Eloquent\Model $model): void
    {
        abort_unless($model->getAttribute('user_id') === $request->user()->familyOwnerId(), 403);
    }
}
