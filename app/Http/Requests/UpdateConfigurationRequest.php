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
            'configurations.prorate_enabled' => ['sometimes', 'required', Rule::in(['0', '1'])],
            'configurations.auto_generate_enabled' => ['sometimes', 'required', Rule::in(['0', '1'])],
            'configurations.auto_generate_day' => ['sometimes', 'required', 'integer', 'between:1,28'],

            'configurations.notification_whatsapp_enabled' => ['sometimes', 'required', Rule::in(['0', '1'])],
            'configurations.notification_telegram_enabled' => ['sometimes', 'required', Rule::in(['0', '1'])],
            'configurations.notify_invoice_issued' => ['sometimes', 'required', Rule::in(['0', '1'])],
            'configurations.notify_payment_received' => ['sometimes', 'required', Rule::in(['0', '1'])],
            'configurations.telegram_admin_chat_ids' => ['sometimes', 'nullable', 'string', 'max:255', 'regex:/^\s*-?\d+(\s*,\s*-?\d+)*\s*$/'],
            'configurations.notify_due_reminder_days' => ['sometimes', 'nullable', 'string', 'max:50', 'regex:/^\s*\d{1,3}(\s*,\s*\d{1,3})*\s*$/'],
            'configurations.notify_overdue_days' => ['sometimes', 'nullable', 'string', 'max:50', 'regex:/^\s*\d{1,3}(\s*,\s*\d{1,3})*\s*$/'],
            'configurations.template_invoice_issued' => ['sometimes', 'required', 'string', 'max:2000'],
            'configurations.template_due_reminder' => ['sometimes', 'required', 'string', 'max:2000'],
            'configurations.template_overdue_reminder' => ['sometimes', 'required', 'string', 'max:2000'],
            'configurations.template_payment_received' => ['sometimes', 'required', 'string', 'max:2000'],

            'configurations.service_prefix' => ['sometimes', 'required', 'alpha_num', 'max:10'],
            'configurations.timezone' => ['sometimes', 'required', 'timezone'],
        ];
    }

    public function messages(): array
    {
        return [
            'configurations.telegram_admin_chat_ids.regex' => 'Chat ID Telegram berupa angka, pisahkan dengan koma. Contoh: 123456789, -100987654321.',
            'configurations.notify_due_reminder_days.regex' => 'Isi angka hari dipisah koma, contoh: 3,1. Kosongkan untuk menonaktifkan.',
            'configurations.notify_overdue_days.regex' => 'Isi angka hari dipisah koma, contoh: 1,7. Kosongkan untuk menonaktifkan.',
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
            'configurations.telegram_admin_chat_ids' => 'chat ID Telegram admin',
            'configurations.notify_due_reminder_days' => 'hari pengingat sebelum jatuh tempo',
            'configurations.notify_overdue_days' => 'hari pengingat setelah jatuh tempo',
            'configurations.template_invoice_issued' => 'template tagihan baru',
            'configurations.template_due_reminder' => 'template pengingat jatuh tempo',
            'configurations.template_overdue_reminder' => 'template lewat jatuh tempo',
            'configurations.template_payment_received' => 'template bukti pembayaran',
            'configurations.timezone' => 'zona waktu',
        ];
    }
}
