<?php

namespace App\Services\Notification\Channels;

interface ChannelDriver
{
    /** Nama driver untuk dicatat di log (mis. "fonnte", "telegram", "log"). */
    public function name(): string;

    /** Driver siap dipakai (kredensial lengkap). */
    public function isConfigured(): bool;

    public function send(string $recipient, string $message): SendResult;
}
