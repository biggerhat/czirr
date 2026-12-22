<?php

namespace App\Http\Requests\Gifts;

use App\Models\GiftIdea;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GiftIdeaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'family_member_id' => ['nullable', 'integer', Rule::exists('family_members', 'id')->where('user_id', $this->user()->familyOwnerId())],
            'recipient_name' => ['nullable', 'string', 'max:80', 'required_without:family_member_id'],
            'title' => ['required', 'string', 'max:150'],
            'occasion' => ['nullable', 'string', 'max:60'],
            'occasion_on' => ['nullable', 'date_format:Y-m-d'],
            // Shown as a link later, so only web addresses are accepted.
            'url' => ['nullable', 'string', 'max:500', 'url:http,https'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'status' => ['sometimes', Rule::in(GiftIdea::STATUSES)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
