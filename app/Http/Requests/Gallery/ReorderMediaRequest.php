<?php

namespace App\Http\Requests\Gallery;

use App\Rules\VisibleGalleryAlbum;
use Illuminate\Foundation\Http\FormRequest;

/** Manual photo order inside an album. Permissions come from the route middleware; ownership from the controller. */
class ReorderMediaRequest extends FormRequest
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
            'album_id' => ['nullable', 'integer', new VisibleGalleryAlbum($ownerId)],
            'ids' => ['required', 'array', 'min:1', 'max:1000'],
            'ids.*' => ['integer'],
        ];
    }
}
