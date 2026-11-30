<?php

namespace Landing\Http\Requests;

use Landing\Support\ImageStore;

class BannerRequest extends LandingRequest
{
    protected function prepareForValidation(): void
    {
        $this->booleanField('is_active', $this->isMethod('POST') && ! $this->route('landingBanner'));
    }

    public function rules(): array
    {
        $creating = ! $this->route('landingBanner');

        return [
            'title' => ['required', 'string', 'max:150'],
            'subtitle' => ['nullable', 'string', 'max:300'],
            'image' => ImageStore::rules($creating),
            'button_label' => ['nullable', 'string', 'max:50', 'required_with:button_url'],
            'button_url' => ['nullable', 'string', 'max:500', self::LINK_RULE, 'required_with:button_label'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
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
        return [
            'title' => 'Judul', 'subtitle' => 'Deskripsi', 'image' => 'Gambar', 'button_label' => 'Teks tombol',
            'button_url' => 'Tautan tombol', 'sort_order' => 'Urutan', 'starts_at' => 'Mulai tayang', 'ends_at' => 'Selesai tayang',
        ];
    }

    public function messages(): array
    {
        return parent::messages() + ImageStore::messages() + [
            'button_url.regex' => 'Tautan tombol harus diawali https://, / atau #.',
            'button_label.required_with' => 'Teks tombol wajib diisi bila tautan diisi.',
            'button_url.required_with' => 'Tautan tombol wajib diisi bila teks tombol diisi.',
        ];
    }
}
