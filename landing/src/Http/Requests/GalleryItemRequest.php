<?php

namespace Landing\Http\Requests;

use Landing\Support\ImageStore;

/** Ubah satu foto galeri. */
class GalleryItemRequest extends LandingRequest
{
    protected function prepareForValidation(): void
    {
        $this->booleanField('is_active');
    }

    public function rules(): array
    {
        return [
            'image' => ImageStore::rules(),
            'category' => ['required', 'string', 'max:100'],
            'title' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['boolean'],
        ];
    }

    public function validated($key = null, $default = null)
    {
        $data = parent::validated($key, $default);
        if ($key === null) {
            $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        }

        return $data;
    }

    public function attributes(): array
    {
        return ['image' => 'Foto', 'category' => 'Kategori', 'title' => 'Judul', 'description' => 'Deskripsi', 'sort_order' => 'Urutan'];
    }

    public function messages(): array
    {
        return parent::messages() + ImageStore::messages();
    }
}
