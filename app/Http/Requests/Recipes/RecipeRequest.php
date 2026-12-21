<?php

namespace App\Http\Requests\Recipes;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create/update a recipe. Ownership of the record itself is checked in the controller. */
class RecipeRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'ingredients' => ['required', 'array', 'min:1'],
            'ingredients.*.name' => ['required', 'string', 'max:255'],
            'ingredients.*.quantity' => ['nullable', 'string', 'max:100'],
            'ingredients.*.unit' => ['nullable', 'string', 'max:50'],
            'ingredients.*.notes' => ['nullable', 'string', 'max:255'],
            'instructions' => ['required', 'string', 'max:40000', fn ($a, $v, $fail) => \App\Support\RichText::text($v) === '' ? $fail('The instructions field is required.') : null],
            'prep_time' => ['required', 'integer', 'min:0'],
            'cook_time' => ['required', 'integer', 'min:0'],
            'servings' => ['required', 'integer', 'min:1'],
            'image_url' => ['nullable', 'string', 'max:2048'],
            'source_url' => ['nullable', 'string', 'max:2048'],
            'cuisine_id' => ['nullable', 'integer', Rule::exists('cuisines', 'id')->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $ownerId))],
            'difficulty' => ['required', 'string', Rule::in(array_column(\App\Enums\RecipeDifficulty::cases(), 'value'))],
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => ['integer', Rule::exists('recipe_tags', 'id')->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $ownerId))],
            'notes' => ['nullable', 'string', 'max:40000'],
        ];
    }
}
