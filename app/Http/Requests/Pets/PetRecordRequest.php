<?php

namespace App\Http\Requests\Pets;

use App\Models\PetRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Vaccine / vet / grooming / supply record. Ownership of the pet/record is checked in the controller. */
class PetRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(PetRecord::KINDS)],
            'title' => ['required', 'string', 'max:160'],
            'occurred_on' => ['required', 'date'],
            'next_due_on' => ['nullable', 'date', 'after:occurred_on'],
            'provider' => ['nullable', 'string', 'max:120'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            // Optional: also book the cost as a budget expense (needs budgeting.create).
            'budget_category_id' => ['nullable', Rule::exists('budget_categories', 'id')->where('user_id', $this->user()->familyOwnerId())],
        ];
    }
}
