<?php

namespace App\Services\Notification\Channels;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * WhatsApp via Fonnte (https://fonnte.com). Token device di .env: FONNTE_TOKEN.
 */
class FonnteDriver implements ChannelDriver
{
    public function __construct(
        private ?string $token,
        private string $url = 'https://api.fonnte.com/send',
    ) {}

    public function name(): string
    {
        return 'fonnte';
    }

    public function isConfigured(): bool
    {
        return filled($this->token);
    }

    public function send(string $recipient, string $message): SendResult
    {
        if (! $this->isConfigured()) {
            return SendResult::failure('FONNTE_TOKEN belum diatur di .env.');
        }

        try {
            $response = Http::asForm()
                ->withHeaders(['Authorization' => $this->token])
                ->timeout(20)
                ->post($this->url, [
                    'target' => $recipient,
                    'message' => $message,
                    'countryCode' => '62',
                ]);
        } catch (ConnectionException $e) {
            return SendResult::failure('Tidak dapat terhubung ke Fonnte: '.$e->getMessage());
        }

        $body = $response->json() ?? [];

        // Fonnte membalas HTTP 200 dengan {"status": false, "reason": "..."} bila gagal.
        if ($response->successful() && ($body['status'] ?? false) === true) {
            $id = $body['id'] ?? null;

            return SendResult::success(is_array($id) ? implode(',', $id) : ($id !== null ? (string) $id : null));
        }

        return SendResult::failure((string) ($body['reason'] ?? $body['detail'] ?? 'HTTP '.$response->status()));
    }
}
