<?php

namespace App\Http\Requests\Calendar;

use App\Models\CalendarSubscription;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CalendarSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('events.edit');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            // Required when adding; on edit the link may stay as it is.
            'url' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'max:2000', 'regex:#^(https?|webcals?)://#i'],
            'color' => ['required', Rule::in(CalendarSubscription::COLORS)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['url.regex' => 'Enter a valid calendar link (https://… or webcal://…).'];
    }
}
