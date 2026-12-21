<?php

namespace App\Http\Requests\Cookbooks;

use App\Enums\ListVisibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create/update a cookbook. Ownership of the cookbook itself is checked in the controller. */
class CookbookRequest extends FormRequest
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
            'description' => ['nullable', 'string'],
            'visibility' => ['required', 'string', Rule::in(array_column(ListVisibility::cases(), 'value'))],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer', Rule::exists('family_members', 'id')->where('user_id', $this->user()->familyOwnerId())],
        ];
    }
}
