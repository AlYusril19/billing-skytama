<?php

namespace App\Services\Notification\Channels;

final class SendResult
{
    private function __construct(
        public readonly bool $ok,
        public readonly ?string $messageId = null,
        public readonly ?string $error = null,
    ) {}

    public static function success(?string $messageId = null): self
    {
        return new self(true, $messageId);
    }

    public static function failure(string $error): self
    {
        return new self(false, null, mb_substr($error, 0, 1000));
    }
}
