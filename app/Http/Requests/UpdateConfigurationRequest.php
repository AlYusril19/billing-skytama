<?php

namespace App\Http\Requests;

use App\Services\Configuration\ConfigurationService;
use App\Services\Customer\CustomerCodeGenerator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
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
            'configurations.due_after_days' => ['sometimes', 'required', 'integer', 'between:0,28'],
            'configurations.prorate_enabled' => ['sometimes', 'required', Rule::in(['0', '1'])],
            'configurations.auto_generate_enabled' => ['sometimes', 'required', Rule::in(['0', '1'])],
            'configurations.auto_generate_day' => ['sometimes', 'required', 'integer', 'between:1,28'],

            'configurations.notification_whatsapp_enabled' => ['sometimes', 'required', Rule::in(['0', '1'])],
            'configurations.notification_telegram_enabled' => ['sometimes', 'required', Rule::in(['0', '1'])],
            'configurations.notify_invoice_issued' => ['sometimes', 'required', Rule::in(['0', '1'])],
            'configurations.notify_payment_received' => ['sometimes', 'required', Rule::in(['0', '1'])],
            'configurations.telegram_admin_chat_ids' => ['sometimes', 'nullable', 'string', 'max:255', 'regex:/^\s*-?\d+(\s*,\s*-?\d+)*\s*$/'],
            'configurations.telegram_network_chat_ids' => ['sometimes', 'nullable', 'string', 'max:255', 'regex:/^\s*-?\d+(\s*,\s*-?\d+)*\s*$/'],
            'configurations.notify_due_reminder_days' => ['sometimes', 'nullable', 'string', 'max:50', 'regex:/^\s*\d{1,3}(\s*,\s*\d{1,3})*\s*$/'],
            'configurations.notify_overdue_days' => ['sometimes', 'nullable', 'string', 'max:50', 'regex:/^\s*\d{1,3}(\s*,\s*\d{1,3})*\s*$/'],
            'configurations.template_invoice_issued' => ['sometimes', 'required', 'string', 'max:2000'],
            'configurations.template_due_reminder' => ['sometimes', 'required', 'string', 'max:2000'],
            'configurations.template_overdue_reminder' => ['sometimes', 'required', 'string', 'max:2000'],
            'configurations.template_payment_received' => ['sometimes', 'required', 'string', 'max:2000'],

            'configurations.service_prefix' => ['sometimes', 'required', 'alpha_num', 'max:10'],
            'configurations.dedicated_admin_fee_percent' => ['sometimes', 'required', 'numeric', 'between:0,100'],
            'configurations.dedicated_bhp_uso_percent' => ['sometimes', 'required', 'numeric', 'between:0,100'],
            'configurations.mitra_price_per_mbps' => ['sometimes', 'required', 'numeric', 'min:0', 'max:9999999999'],
            'configurations.mitra_prorate_days' => ['sometimes', 'required', 'integer', 'between:0,31'],

            'configurations.customer_code_prefix' => ['sometimes', 'nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9\-\/._]*$/'],
            'configurations.customer_code_format' => ['sometimes', 'required', 'string', 'max:40'],
            'configurations.customer_code_digits' => ['sometimes', 'required', 'integer', 'between:3,10'],
            'configurations.customer_code_start' => ['sometimes', 'required', 'integer', 'between:1,999999999'],
            'configurations.customer_code_reset' => ['sometimes', 'required', Rule::in(CustomerCodeGenerator::RESETS)],
            'configurations.timezone' => ['sometimes', 'required', 'timezone'],
        ];
    }

    public function messages(): array
    {
        return [
            'configurations.telegram_admin_chat_ids.regex' => 'Chat ID Telegram berupa angka, pisahkan dengan koma. Contoh: 123456789, -100987654321.',
            'configurations.telegram_network_chat_ids.regex' => 'Chat ID Telegram berupa angka, pisahkan dengan koma. Contoh: -100987654321.',
            'configurations.notify_due_reminder_days.regex' => 'Isi angka hari dipisah koma, contoh: 3,1. Kosongkan untuk menonaktifkan.',
            'configurations.notify_overdue_days.regex' => 'Isi angka hari dipisah koma, contoh: 1,7. Kosongkan untuk menonaktifkan.',
            'configurations.customer_code_prefix.regex' => 'Prefix hanya boleh huruf, angka, dan tanda - / . _',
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
            'configurations.due_after_days' => 'jatuh tempo (hari setelah tanggal tagihan)',
            'configurations.auto_generate_enabled' => 'generate otomatis',
            'configurations.auto_generate_day' => 'tanggal generate otomatis',
            'configurations.service_prefix' => 'prefix layanan',
            'configurations.telegram_admin_chat_ids' => 'chat ID Telegram admin',
            'configurations.telegram_network_chat_ids' => 'chat ID Telegram jaringan',
            'configurations.notify_due_reminder_days' => 'hari pengingat sebelum jatuh tempo',
            'configurations.notify_overdue_days' => 'hari pengingat setelah jatuh tempo',
            'configurations.template_invoice_issued' => 'template tagihan baru',
            'configurations.template_due_reminder' => 'template pengingat jatuh tempo',
            'configurations.template_overdue_reminder' => 'template lewat jatuh tempo',
            'configurations.template_payment_received' => 'template bukti pembayaran',
            'configurations.timezone' => 'zona waktu',
            'configurations.customer_code_prefix' => 'prefix kode pelanggan',
            'configurations.customer_code_format' => 'pola kode pelanggan',
            'configurations.customer_code_digits' => 'jumlah digit nomor urut',
            'configurations.customer_code_start' => 'nomor urut awal',
            'configurations.customer_code_reset' => 'pengulangan nomor urut',
        ];
    }

    /** Kombinasi pengaturan kode pelanggan harus menghasilkan kode yang sah. */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $input = (array) $this->input('configurations', []);
            $keys = array_keys(CustomerCodeGenerator::DEFAULTS);
            if (array_intersect($keys, array_keys($input)) === [] || $validator->errors()->hasAny(array_map(fn ($k) => "configurations.{$k}", $keys))) {
                return;
            }
            $values = [];
            foreach ($keys as $key) {
                // Isian kosong (prefix) tetap dihitung sebagai kosong, bukan nilai tersimpan.
                $values[$key] = array_key_exists($key, $input)
                    ? $input[$key]
                    : app(ConfigurationService::class)->get($key, CustomerCodeGenerator::DEFAULTS[$key]);
            }
            if ($problem = CustomerCodeGenerator::problem($values)) {
                $validator->errors()->add('configurations.customer_code_format', $problem);
            }
        });
    }
}
