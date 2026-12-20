<?php

namespace App\Http\Requests\Gallery;

use App\Rules\VisibleGalleryAlbum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Registers a pending upload. Permissions come from the route middleware; ownership from the controller. */
class InitUploadRequest extends FormRequest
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
            'mime' => ['required', 'string', Rule::in([...config('gallery.image_mimes'), ...config('gallery.video_mimes')])],
            'size' => ['required', 'integer', 'min:1', 'max:'.config('gallery.max_bytes')],
            'width' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'height' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'duration' => ['nullable', 'integer', 'min:0', 'max:864000'],
            'taken_at' => ['nullable', 'date'],
            'album_id' => ['nullable', 'integer', new VisibleGalleryAlbum($ownerId)],
            'has_thumb' => ['boolean'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'fingerprint' => ['nullable', 'string', 'size:64', 'regex:/^[a-f0-9]+$/'],
        ];
    }
}
