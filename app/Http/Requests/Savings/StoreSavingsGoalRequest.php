<?php

namespace App\Http\Requests\Savings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A savings goal. Whether the user may set it for that member is checked in the controller. */
class StoreSavingsGoalRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:120'],
            'target' => ['required', 'numeric', 'between:0.01,100000'],
        ];
    }
}
