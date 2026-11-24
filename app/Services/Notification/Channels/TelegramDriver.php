<?php

namespace App\Services\Notification\Channels;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Telegram Bot API. Token bot di .env: TELEGRAM_BOT_TOKEN.
 */
class TelegramDriver implements ChannelDriver
{
    public function __construct(private ?string $token) {}

    public function name(): string
    {
        return 'telegram';
    }

    public function isConfigured(): bool
    {
        return filled($this->token);
    }

    public function send(string $recipient, string $message): SendResult
    {
        if (! $this->isConfigured()) {
            return SendResult::failure('TELEGRAM_BOT_TOKEN belum diatur di .env.');
        }

        try {
            $response = Http::timeout(20)->post(
                "https://api.telegram.org/bot{$this->token}/sendMessage",
                [
                    'chat_id' => $recipient,
                    'text' => $message,
                    'disable_web_page_preview' => true,
                ]
            );
        } catch (ConnectionException) {
            // Pesan exception memuat URL berisi token: jangan disimpan ke log.
            return SendResult::failure('Tidak dapat terhubung ke Telegram.');
        }

        $body = $response->json() ?? [];

        if ($response->successful() && ($body['ok'] ?? false) === true) {
            return SendResult::success(isset($body['result']['message_id']) ? (string) $body['result']['message_id'] : null);
        }

        return SendResult::failure((string) ($body['description'] ?? 'HTTP '.$response->status()));
    }
}
