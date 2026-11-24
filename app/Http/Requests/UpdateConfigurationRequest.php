<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateConfigurationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'configurations' => ['required', 'array'],

            'configurations.company_name' => ['sometimes', 'required', 'string', 'max:255'],
            'configurations.company_short_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'configurations.company_address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'configurations.company_phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'configurations.company_email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'configurations.company_logo' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],

            'configurations.billing_mode' => ['sometimes', 'required', Rule::in(['global', 'per_service'])],
            'configurations.billing_day' => ['sometimes', 'required', 'integer', 'between:1,28'],
            'configurations.invoice_prefix' => ['sometimes', 'required', 'alpha_num', 'max:10'],
            'configurations.suspend_after_days' => ['sometimes', 'required', 'integer', 'between:0,365'],
            'configurations.auto_generate_enabled' => ['sometimes', 'required', Rule::in(['0', '1'])],
            'configurations.auto_generate_day' => ['sometimes', 'required', 'integer', 'between:1,28'],

            'configurations.service_prefix' => ['sometimes', 'required', 'alpha_num', 'max:10'],
            'configurations.timezone' => ['sometimes', 'required', 'timezone'],
        ];
    }

    public function attributes(): array
    {
        return [
            'configurations.company_name' => 'nama perusahaan',
            'configurations.company_email' => 'email perusahaan',
            'configurations.company_logo' => 'logo perusahaan',
            'configurations.billing_mode' => 'mode penagihan',
            'configurations.billing_day' => 'tanggal penagihan',
            'configurations.invoice_prefix' => 'prefix invoice',
            'configurations.suspend_after_days' => 'batas hari suspend',
            'configurations.auto_generate_enabled' => 'generate otomatis',
            'configurations.auto_generate_day' => 'tanggal generate otomatis',
            'configurations.service_prefix' => 'prefix layanan',
            'configurations.timezone' => 'zona waktu',
        ];
    }
}
