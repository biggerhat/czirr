<?php

namespace App\Http\Requests\Chores;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create/update a chore. Ownership of the record itself is checked in the controller. */
class ChoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],
            'is_active' => ['boolean'],
            'points' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'requires_approval' => ['sometimes', 'boolean'],
            'rotates_weekly' => ['sometimes', 'boolean'],
            'rotation_paused' => ['sometimes', 'boolean'],
            'rotation_member_ids' => ['sometimes', 'array', 'max:20'],
            'rotation_member_ids.*' => ['integer', 'distinct', Rule::exists('family_members', 'id')->where('user_id', $this->user()->familyOwnerId())],
        ];
    }
}
