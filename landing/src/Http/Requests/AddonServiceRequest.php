<?php

namespace Landing\Http\Requests;

use Illuminate\Validation\Rule;
use Landing\Models\AddonService;
use Landing\Support\ImageStore;

class AddonServiceRequest extends LandingRequest
{
    protected function prepareForValidation(): void
    {
        $this->booleanField('is_active', ! $this->route('landingService'));
        $this->booleanField('remove_image');
        $this->richFields('description');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'slug' => ['nullable', 'string', 'max:150', 'alpha_dash:ascii'],
            'category' => ['required', 'string', 'max:100'],
            'summary' => ['nullable', 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:30000'],
            'image' => ImageStore::rules(),
            'remove_image' => ['boolean'],
            'contact_target' => ['required', Rule::in(array_keys(AddonService::TARGETS))],
            'button_label' => ['nullable', 'string', 'max:50'],
            'contact_message' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'Nama layanan', 'slug' => 'Slug URL', 'category' => 'Kategori', 'summary' => 'Ringkasan',
            'description' => 'Deskripsi', 'image' => 'Gambar', 'contact_target' => 'Tujuan kontak',
            'button_label' => 'Teks tombol', 'contact_message' => 'Pesan WhatsApp', 'sort_order' => 'Urutan',
        ];
    }

    public function messages(): array
    {
        return parent::messages() + ImageStore::messages() + ['slug.alpha_dash' => 'Slug hanya boleh huruf, angka, dan tanda hubung.'];
    }
}
