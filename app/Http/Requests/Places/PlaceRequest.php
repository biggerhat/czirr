<?php

namespace App\Http\Requests\Places;

use App\Models\Place;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create/update a place. Ownership of the place itself is checked in the controller. */
class PlaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(Place::CATEGORIES)],
            'status' => ['required', Rule::in(Place::STATUSES)],
            'is_favorite' => ['sometimes', 'boolean'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'address' => ['nullable', 'string', 'max:255'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lon'],
            'lon' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'best_for' => ['nullable', 'string', 'max:200'],
            'amenities' => ['nullable', 'array', 'max:'.count(Place::AMENITIES)],
            'amenities.*' => ['string', Rule::in(array_keys(Place::AMENITIES))],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
