<?php

namespace App\Http\Requests\Gallery;

use App\Rules\VisibleGalleryAlbum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A bulk action over up to 500 items. Permissions come from the route middleware; ownership from the controller. */
class BulkMediaRequest extends FormRequest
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
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['move', 'favorite', 'tag_add', 'tag_remove', 'people_add', 'people_remove', 'delete'])],
            'album_id' => ['nullable', 'integer', new VisibleGalleryAlbum($ownerId)],
            'value' => ['nullable', 'boolean'],
            'tags' => ['nullable', 'array', 'max:30'],
            'tags.*' => ['string', 'max:40'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer', Rule::exists('family_members', 'id')->where('user_id', $ownerId)],
            'pet_ids' => ['nullable', 'array'],
            'pet_ids.*' => ['integer', Rule::exists('pets', 'id')->where('user_id', $ownerId)],
            'person_ids' => ['nullable', 'array'],
            'person_ids.*' => ['integer', Rule::exists('gallery_people', 'id')->where('user_id', $ownerId)],
        ];
    }
}
