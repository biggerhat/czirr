<?php

namespace App\Http\Requests\Pets;

use Illuminate\Foundation\Http\FormRequest;

/** Medication schedule. Ownership of the pet/record is checked in the controller. */
class PetMedicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'dose' => ['nullable', 'string', 'max:120'],
            'times' => ['required', 'array', 'min:1', 'max:6'],
            'times.*' => ['required', 'date_format:H:i', 'distinct'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ];
    }
}
