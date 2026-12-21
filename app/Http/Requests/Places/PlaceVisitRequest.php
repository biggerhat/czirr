<?php

namespace App\Http\Requests\Places;

use Illuminate\Foundation\Http\FormRequest;

/** A visit to a place ("went June 14 — loved the zipline"). */
class PlaceVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'visited_on' => ['required', 'date', 'before_or_equal:'.$this->user()->localNow()->addDay()->toDateString()],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
