<?php

namespace App\Http\Requests\Savings;

use Illuminate\Foundation\Http\FormRequest;

/** Weekly allowance settings. Who may set it is checked in the controller. */
class UpdateAllowanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'weekly_amount' => ['required', 'numeric', 'between:0,1000'],
            'per_point' => ['required', 'numeric', 'between:0,10'],
            'pay_day' => ['required', 'integer', 'between:0,6'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
