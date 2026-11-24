<?php

namespace App\Services\Notification\Channels;

use Illuminate\Support\Facades\Log;

/**
 * Driver uji: pesan hanya ditulis ke storage/logs/laravel.log, tidak dikirim.
 * Default bila provider belum diatur di .env.
 */
class LogDriver implements ChannelDriver
{
    public function __construct(private string $channel) {}

    public function name(): string
    {
        return 'log';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function send(string $recipient, string $message): SendResult
    {
        Log::info("[notifikasi:{$this->channel}] ke {$recipient}", ['message' => $message]);

        return SendResult::success();
    }
}
