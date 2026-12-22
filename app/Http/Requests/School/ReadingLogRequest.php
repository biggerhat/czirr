<?php

namespace App\Http\Requests\School;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReadingLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'family_member_id' => ['required', 'integer', Rule::exists('family_members', 'id')->where('user_id', $this->user()->familyOwnerId())],
            'title' => ['required', 'string', 'max:150'],
            'read_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->user()->localNow()->addDay()->toDateString()],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
