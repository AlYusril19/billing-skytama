<?php

namespace Landing\Http\Requests;

use Illuminate\Validation\Rule;
use Landing\Models\PackageDisplay;
use Landing\Models\Promo;
use Landing\Support\ImageStore;

class PromoRequest extends LandingRequest
{
    protected function prepareForValidation(): void
    {
        $this->booleanField('remove_image');
        $this->richFields('description');
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'slug' => ['nullable', 'string', 'max:150', 'alpha_dash:ascii'],
            'description' => ['nullable', 'string', 'max:30000'],
            'image' => ImageStore::rules(),
            'remove_image' => ['boolean'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'status' => ['required', Rule::in(array_keys(Promo::STATUSES))],
            // Paket diambil dari Billing (aktif) dan harus berstatus "Aktif" di landing.
            'package_ids' => ['required', 'array', 'min:1'],
            'package_ids.*' => ['integer', 'distinct', Rule::exists('landing_package_displays', 'service_package_id')->where('status', PackageDisplay::STATUS_ACTIVE)],
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => 'Judul promo', 'slug' => 'Slug URL', 'description' => 'Deskripsi', 'image' => 'Gambar promo',
            'starts_at' => 'Mulai', 'ends_at' => 'Berakhir', 'status' => 'Status', 'package_ids' => 'Paket internet',
        ];
    }

    public function messages(): array
    {
        return parent::messages() + ImageStore::messages() + [
            'package_ids.required' => 'Pilih minimal satu paket internet.',
            'package_ids.*.exists' => 'Paket harus berstatus Aktif di Tampilan Paket landing page.',
            'slug.alpha_dash' => 'Slug hanya boleh huruf, angka, dan tanda hubung.',
        ];
    }
}
