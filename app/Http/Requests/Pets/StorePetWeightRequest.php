<?php

namespace App\Http\Requests\Pets;

use Illuminate\Foundation\Http\FormRequest;

/** A weigh-in (always kilograms; the browser converts). Ownership of the pet/record is checked in the controller. */
class StorePetWeightRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'measured_on' => ['required', 'date', 'before_or_equal:today'],
            'weight_kg' => ['required', 'numeric', 'min:0.01', 'max:2000'],
        ];
    }
}
