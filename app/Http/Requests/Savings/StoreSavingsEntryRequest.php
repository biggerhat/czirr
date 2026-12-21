<?php

namespace App\Http\Requests\Savings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A deposit (positive) or withdrawal (negative) for one family member. */
class StoreSavingsEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $ownerId = $this->user()->familyOwnerId();

        return [
            'family_member_id' => ['required', 'integer', Rule::exists('family_members', 'id')->where('user_id', $ownerId)],
            'amount' => ['required', 'numeric', 'not_in:0', 'between:-100000,100000'],
            'note' => ['nullable', 'string', 'max:255'],
            'entry_date' => ['nullable', 'date'],
        ];
    }
}
