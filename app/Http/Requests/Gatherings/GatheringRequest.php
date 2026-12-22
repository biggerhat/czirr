<?php

namespace App\Http\Requests\Gatherings;

use Illuminate\Foundation\Http\FormRequest;

class GatheringRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            // The browser sends the host's local date and time; the controller converts it with their timezone.
            'starts_local' => ['required', 'date_format:Y-m-d\TH:i'],
            'location' => ['nullable', 'string', 'max:200'],
            'host_name' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:1500'],
            'potluck' => ['boolean'],
            'rsvp_open' => ['sometimes', 'boolean'],
        ];
    }
}
