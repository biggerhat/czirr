<?php

namespace App\Http\Requests\Gallery;

use App\Rules\VisibleGalleryAlbum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Caption, favourite, album, tags, people and links of one item. Permissions come from the route middleware; ownership from the controller. */
class UpdateMediaItemRequest extends FormRequest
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
            'caption' => ['nullable', 'string', 'max:1000'],
            'is_favorite' => ['boolean'],
            'taken_at' => ['nullable', 'date'],
            'album_id' => ['nullable', 'integer', new VisibleGalleryAlbum($ownerId)],
            'tags' => ['nullable', 'array', 'max:30'],
            'tags.*' => ['string', 'max:40'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer', Rule::exists('family_members', 'id')->where('user_id', $ownerId)],
            'pet_ids' => ['nullable', 'array'],
            'pet_ids.*' => ['integer', Rule::exists('pets', 'id')->where('user_id', $ownerId)],
            'person_ids' => ['nullable', 'array'],
            'person_ids.*' => ['integer', Rule::exists('gallery_people', 'id')->where('user_id', $ownerId)],
            'event_id' => ['nullable', 'integer', Rule::exists('events', 'id')->where('user_id', $ownerId)],
            'recipe_id' => ['nullable', 'integer', Rule::exists('recipes', 'id')->where('user_id', $ownerId)],
        ];
    }
}
