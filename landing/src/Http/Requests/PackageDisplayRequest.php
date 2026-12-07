<?php

namespace Landing\Http\Requests;

use Illuminate\Validation\Rule;
use Landing\Models\PackageDisplay;

/** Info pemasaran & status publikasi paket. Harga/nama/kecepatan tidak bisa diubah di sini (milik Billing). */
class PackageDisplayRequest extends LandingRequest
{
    protected function prepareForValidation(): void
    {
        $this->linesField('highlights');
        $this->linesField('facilities');
        $this->richFields('extra_info');
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(array_keys(PackageDisplay::STATUSES))],
            'slug' => ['nullable', 'string', 'max:150', 'alpha_dash:ascii'],
            'tagline' => ['nullable', 'string', 'max:150'],
            'badge' => ['nullable', 'string', 'max:40'],
            'highlights' => ['nullable', 'array', 'max:12'],
            'highlights.*' => ['string', 'max:100'],
            'facilities' => ['nullable', 'array', 'max:20'],
            'facilities.*' => ['string', 'max:150'],
            'usage_note' => ['nullable', 'string', 'max:2000'],
            'extra_info' => ['nullable', 'string', 'max:20000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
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
            'status' => 'Status publikasi', 'slug' => 'Slug URL', 'tagline' => 'Tagline', 'badge' => 'Label',
            'highlights' => 'Keunggulan', 'highlights.*' => 'Keunggulan', 'facilities' => 'Fasilitas', 'facilities.*' => 'Fasilitas',
            'usage_note' => 'Keterangan penggunaan', 'extra_info' => 'Informasi tambahan', 'sort_order' => 'Urutan',
        ];
    }

    public function messages(): array
    {
        return parent::messages() + ['slug.alpha_dash' => 'Slug hanya boleh huruf, angka, dan tanda hubung.'];
    }
}
