<?php

namespace App\Services\Notification;

use App\Models\NotificationLog;
use App\Services\Notification\Channels\ChannelDriver;
use App\Services\Notification\Channels\FonnteDriver;
use App\Services\Notification\Channels\LogDriver;
use App\Services\Notification\Channels\TelegramDriver;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Antrian & pengiriman notifikasi.
 *
 * Alur: queue() mencatat pesan berstatus "pending" → dispatchPending()
 * (scheduler `notifications:dispatch`) mengirimnya lewat driver channel.
 * send() dipakai untuk kirim langsung (tombol manual / pesan uji).
 */
class NotificationService
{
    /** @var array<string, ChannelDriver> */
    private array $drivers = [];

    /**
     * Catat pesan ke antrian. Bila dedupeKey sudah pernah dipakai, pesan
     * tidak dibuat lagi dan null dikembalikan.
     *
     * @param  array{customer_id?: ?int, billing_id?: ?int, payment_id?: ?int, created_by?: ?int, recipient_name?: ?string}  $context
     */
    public function queue(
        string $channel,
        string $type,
        string $recipient,
        string $message,
        array $context = [],
        ?string $dedupeKey = null
    ): ?NotificationLog {
        if ($dedupeKey !== null && NotificationLog::where('dedupe_key', $dedupeKey)->exists()) {
            return null;
        }

        try {
            return NotificationLog::create([
                'channel' => $channel,
                'type' => $type,
                'recipient' => $recipient,
                'message' => $message,
                'status' => NotificationLog::STATUS_PENDING,
                'dedupe_key' => $dedupeKey,
            ] + array_intersect_key($context, array_flip([
                'customer_id', 'billing_id', 'payment_id', 'created_by', 'recipient_name',
            ])));
        } catch (UniqueConstraintViolationException) {
            return null; // proses lain sudah mencatat pesan yang sama
        }
    }

    /**
     * Kirim pesan pending (dan gagal yang masih boleh dicoba ulang).
     *
     * @return array{sent: int, failed: int}
     */
    public function dispatchPending(int $limit = 30): array
    {
        $result = ['sent' => 0, 'failed' => 0];

        // Pesan yang macet di status "sending" (proses terhenti) dikembalikan agar dicoba ulang.
        NotificationLog::query()
            ->where('status', NotificationLog::STATUS_SENDING)
            ->where('updated_at', '<=', now()->subMinutes(15))
            ->update([
                'status' => NotificationLog::STATUS_FAILED,
                'last_error' => 'Proses kirim terhenti, akan dicoba ulang.',
                'updated_at' => now()->subMinutes(10),
            ]);

        $logs = NotificationLog::query()
            ->where(fn ($q) => $q
                ->where('status', NotificationLog::STATUS_PENDING)
                ->orWhere(fn ($q) => $q
                    ->where('status', NotificationLog::STATUS_FAILED)
                    ->where('attempts', '<', NotificationLog::MAX_ATTEMPTS)
                    ->where('updated_at', '<=', now()->subMinutes(10))))
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($logs as $log) {
            $sent = $this->send($log);

            if ($sent === null) {
                continue; // sudah diambil proses lain
            }

            $result[$sent ? 'sent' : 'failed']++;
        }

        return $result;
    }

    /**
     * Kirim satu pesan sekarang.
     *
     * @return bool|null true terkirim, false gagal, null bila sedang/sudah diproses lain
     */
    public function send(NotificationLog $log): ?bool
    {
        // Klaim atomik: hanya satu proses yang boleh mengirim pesan ini.
        $claimed = NotificationLog::query()
            ->whereKey($log->getKey())
            ->whereIn('status', [NotificationLog::STATUS_PENDING, NotificationLog::STATUS_FAILED])
            ->update(['status' => NotificationLog::STATUS_SENDING, 'updated_at' => now()]);

        if ($claimed === 0) {
            return null;
        }

        $driver = $this->driver($log->channel);

        try {
            $result = $driver->send($log->recipient, $log->message);
        } catch (\Throwable $e) {
            report($e);
            $result = Channels\SendResult::failure('Kesalahan sistem: '.class_basename($e));
        }

        $log->forceFill([
            'status' => $result->ok ? NotificationLog::STATUS_SENT : NotificationLog::STATUS_FAILED,
            'attempts' => $log->attempts + 1,
            'driver' => $driver->name(),
            'provider_message_id' => $result->messageId,
            'last_error' => $result->error,
            'sent_at' => $result->ok ? now() : null,
        ])->save();

        return $result->ok;
    }

    public function driver(string $channel): ChannelDriver
    {
        return $this->drivers[$channel] ??= match ($channel) {
            NotificationLog::CHANNEL_WHATSAPP => match (config('services.whatsapp.driver')) {
                'fonnte' => new FonnteDriver(config('services.whatsapp.fonnte_token'), config('services.whatsapp.fonnte_url')),
                default => new LogDriver($channel),
            },
            NotificationLog::CHANNEL_TELEGRAM => match (config('services.telegram.driver')) {
                'telegram' => new TelegramDriver(config('services.telegram.bot_token')),
                default => new LogDriver($channel),
            },
            default => throw new \InvalidArgumentException("Channel notifikasi tidak dikenal: {$channel}"),
        };
    }

    /** Ganti driver (untuk pengujian). */
    public function useDriver(string $channel, ChannelDriver $driver): void
    {
        $this->drivers[$channel] = $driver;
    }

    /**
     * Normalisasi nomor WhatsApp Indonesia ke format 62xxxxxxxxxx.
     * "0812-3456-7890" / "+62 812 3456 7890" / "812345678" → "6281234567890".
     * Mengembalikan null bila bukan nomor yang valid.
     */
    public static function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        return preg_match('/^62\d{8,13}$/', $digits) ? $digits : null;
    }
}
