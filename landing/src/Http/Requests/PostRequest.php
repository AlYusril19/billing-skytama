<?php

namespace Landing\Http\Requests;

use Illuminate\Validation\Rule;
use Landing\Models\Post;
use Landing\Support\ImageStore;

class PostRequest extends LandingRequest
{
    protected function prepareForValidation(): void
    {
        $this->booleanField('remove_image');
        $this->richFields('body');
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:200', 'alpha_dash:ascii'],
            'category' => ['required', Rule::in(array_keys(Post::CATEGORIES))],
            'excerpt' => ['nullable', 'string', 'max:400'],
            'body' => ['required', 'string', 'max:100000'],
            'image' => ImageStore::rules(),
            'remove_image' => ['boolean'],
            'status' => ['required', Rule::in(array_keys(Post::STATUSES))],
            'published_at' => ['nullable', 'date'],
            'event_date' => ['nullable', 'date'],
            'event_location' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => 'Judul', 'slug' => 'Slug URL', 'category' => 'Kategori', 'excerpt' => 'Ringkasan', 'body' => 'Isi',
            'image' => 'Gambar utama', 'status' => 'Status', 'published_at' => 'Tanggal publikasi',
            'event_date' => 'Tanggal acara', 'event_location' => 'Lokasi acara',
        ];
    }

    public function messages(): array
    {
        return parent::messages() + ImageStore::messages() + ['slug.alpha_dash' => 'Slug hanya boleh huruf, angka, dan tanda hubung.'];
    }
}
