<?php

namespace Landing\Http\Requests;

use Landing\Support\ImageStore;

/** Upload banyak foto galeri sekaligus (images[]). */
class GalleryUploadRequest extends LandingRequest
{
    protected function prepareForValidation(): void
    {
        $this->booleanField('is_active', true);
    }

    public function rules(): array
    {
        return [
            'images' => ['required', 'array', 'min:1', 'max:'.config('landing.upload.gallery_max_files')],
            'images.*' => ImageStore::rules(true),
            'category' => ['required', 'string', 'max:100'],
            'title' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['images' => 'Foto', 'images.*' => 'Foto', 'category' => 'Kategori', 'title' => 'Judul', 'description' => 'Deskripsi'];
    }

    public function messages(): array
    {
        return parent::messages() + ImageStore::messages('images.*') + [
            'images.required' => 'Pilih minimal satu foto.',
            'images.max' => 'Maksimal :max foto sekali unggah.',
        ];
    }
}
