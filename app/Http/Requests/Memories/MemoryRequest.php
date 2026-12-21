<?php

namespace App\Http\Requests\Memories;

use App\Models\Memory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create/update a journal entry. Ownership of the entry itself is checked in the controller. */
class MemoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $member = Rule::exists('family_members', 'id')->where('user_id', $this->user()->familyOwnerId());

        return [
            'kind' => ['required', Rule::in(Memory::KINDS)],
            'title' => ['nullable', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:2000'],
            'happened_on' => ['required', 'date', 'before_or_equal:'.$this->user()->localNow()->addDay()->toDateString()],
            'family_member_id' => [Rule::requiredIf($this->input('kind') === 'quote'), 'nullable', 'integer', $member],
            'people' => ['nullable', 'array', 'max:30'],
            'people.*' => ['integer', $member],
            'photos' => ['nullable', 'array', 'max:'.Memory::MAX_PHOTOS],
            'photos.*' => ['integer', Rule::exists('media_items', 'id')
                ->where('user_id', $this->user()->familyOwnerId())->where('status', 'ready')],
        ];
    }
}
