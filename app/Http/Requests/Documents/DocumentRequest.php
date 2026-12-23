<?php

namespace App\Http\Requests\Documents;

use App\Models\FamilyDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DocumentRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(FamilyDocument::CATEGORIES)],
            'family_member_id' => ['nullable', 'integer', Rule::exists('family_members', 'id')->where('user_id', $ownerId)],
            'vehicle_id' => ['nullable', 'integer', Rule::exists('vehicles', 'id')->where('user_id', $ownerId)],
            'expires_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ];
    }
}
