<?php

namespace App\Http\Requests\Health;

use App\Models\HealthRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HealthRecordRequest extends FormRequest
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
            'kind' => ['required', Rule::in(HealthRecord::KINDS)],
            'title' => ['required', 'string', 'max:120'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->user()->localNow()->addDay()->toDateString()],
            'provider' => ['nullable', 'string', 'max:120'],
            'next_due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:occurred_on'],
            'notes' => ['nullable', 'string', 'max:1500'],
        ];
    }
}
