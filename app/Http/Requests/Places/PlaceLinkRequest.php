<?php

namespace App\Http\Requests\Places;

use Illuminate\Foundation\Http\FormRequest;

/** A labelled web link on a place (http/https only — it's rendered as an anchor). */
class PlaceLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:80'],
            'url' => ['required', 'string', 'url:http,https', 'max:500'],
        ];
    }
}
