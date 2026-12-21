<?php

namespace App\Http\Requests\Weather;

use Illuminate\Foundation\Http\FormRequest;

class WeatherLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('family.edit');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'location' => ['required', 'string', 'max:120'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lon' => ['required', 'numeric', 'between:-180,180'],
            'unit' => ['required', 'in:f,c'],
        ];
    }
}
