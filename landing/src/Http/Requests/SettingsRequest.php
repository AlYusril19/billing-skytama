<?php

namespace Landing\Http\Requests;

use App\Services\Notification\NotificationService;
use Landing\Support\LandingSettings;

class SettingsRequest extends LandingRequest
{
    protected function prepareForValidation(): void
    {
        $this->booleanField('use_whatsapp_gateway');
    }

    public function rules(): array
    {
        $rules = [];
        foreach (LandingSettings::FIELDS as $key => [, , $type]) {
            $rules[$key] = match ($type) {
                'boolean' => ['boolean'],
                'phone' => ['nullable', 'string', 'max:20', function ($attribute, $value, $fail) {
                    if (filled($value) && NotificationService::normalizePhone($value) === null) {
                        $fail('Nomor WhatsApp tidak valid. Contoh: 0812xxxxxxxx.');
                    }
                }],
                'url' => ['nullable', 'url:https', 'max:1000'],
                'textarea', 'lines' => ['nullable', 'string', 'max:5000'],
                default => ['nullable', 'string', 'max:255'],
            };
        }
        $rules['maps_embed_url'][] = 'starts_with:https://www.google.com/maps/embed';

        return $rules;
    }

    public function attributes(): array
    {
        return array_map(fn (array $field) => $field[0], LandingSettings::FIELDS);
    }

    public function messages(): array
    {
        return parent::messages() + ['maps_embed_url.starts_with' => 'Gunakan URL embed dari Google Maps (Bagikan → Sematkan peta), diawali https://www.google.com/maps/embed.'];
    }
}
