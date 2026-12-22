<?php

namespace App\Http\Requests\Vehicles;

use Illuminate\Foundation\Http\FormRequest;

class VehicleRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:100'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->user()->localNow()->addDay()->toDateString()],
            'odometer' => ['nullable', 'integer', 'min:0', 'max:5000000'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'next_due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:occurred_on'],
            'next_due_odometer' => ['nullable', 'integer', 'min:0', 'max:5000000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
