<?php

namespace Landing\Http\Requests;

use App\Services\Notification\NotificationService;
use Illuminate\Validation\Rule;
use Landing\Services\SiteContent;

/**
 * Form daftar pasang baru (publik). Paket harus yang sedang ditawarkan.
 * Field `website` adalah honeypot: diisi bot → ditolak.
 */
class RegistrationRequest extends LandingRequest
{
    public function rules(): array
    {
        $slugs = app(SiteContent::class)->packages()->pluck('slug')->all();

        return [
            'name' => ['required', 'string', 'max:100'],
            'whatsapp' => ['required', 'string', 'max:20', function ($attribute, $value, $fail) {
                if (NotificationService::normalizePhone($value) === null) {
                    $fail('Nomor WhatsApp tidak valid. Contoh: 0812xxxxxxxx.');
                }
            }],
            'address' => ['required', 'string', 'max:300'],
            'package_slug' => ['required', 'string', Rule::in($slugs)],
            'location' => ['nullable', 'string', 'max:300'],
            'notes' => ['nullable', 'string', 'max:500'],
            'website' => ['prohibited'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'Nama', 'whatsapp' => 'Nomor WhatsApp', 'address' => 'Alamat pemasangan',
            'package_slug' => 'Paket internet', 'location' => 'Lokasi', 'notes' => 'Catatan',
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'package_slug.in' => 'Paket yang dipilih sudah tidak tersedia. Silakan pilih paket lain.',
            'website.prohibited' => 'Permintaan tidak dapat diproses.',
        ];
    }
}
