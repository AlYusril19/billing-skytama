<?php

namespace App\Http\Requests;

use App\Models\NotificationLog;
use App\Services\Notification\NotificationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SendTestNotificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'channel' => ['required', Rule::in(array_keys(NotificationLog::CHANNELS))],
            'recipient' => ['required', 'string', 'max:50'],
            'message' => ['required', 'string', 'max:2000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($this->input('channel') === NotificationLog::CHANNEL_WHATSAPP
                    && NotificationService::normalizePhone($this->input('recipient')) === null) {
                    $validator->errors()->add('recipient', 'Nomor WhatsApp tidak valid. Contoh: 081234567890.');
                }

                if ($this->input('channel') === NotificationLog::CHANNEL_TELEGRAM
                    && ! preg_match('/^-?\d{3,20}$|^@\w{4,}$/', (string) $this->input('recipient'))) {
                    $validator->errors()->add('recipient', 'Chat ID Telegram tidak valid. Contoh: 123456789.');
                }
            },
        ];
    }

    /** Nomor/chat id yang sudah dinormalisasi. */
    public function recipient(): string
    {
        return $this->input('channel') === NotificationLog::CHANNEL_WHATSAPP
            ? NotificationService::normalizePhone($this->input('recipient'))
            : trim((string) $this->input('recipient'));
    }

    public function attributes(): array
    {
        return [
            'channel' => 'channel',
            'recipient' => 'penerima',
            'message' => 'pesan',
        ];
    }
}
