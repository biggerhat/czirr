<?php

namespace App\Http\Requests\Pets;

use App\Models\PetLog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A quick-tap care log (fed, walked, potty…). Ownership of the pet/record is checked in the controller. */
class StorePetLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(PetLog::KINDS)],
            'logged_at' => ['nullable', 'date', 'before_or_equal:now'],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'notes' => ['nullable', 'string', 'max:300'],
        ];
    }
}
