<?php

namespace App\Http\Requests\School;

use App\Models\SchoolItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create/update homework or a form. Ownership of the item itself is checked in the controller. */
class SchoolItemRequest extends FormRequest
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
            'kind' => ['required', Rule::in(SchoolItem::KINDS)],
            'title' => ['required', 'string', 'max:150'],
            'subject' => ['nullable', 'string', 'max:60'],
            'due_on' => [Rule::requiredIf($this->input('kind') === 'assignment'), 'nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
