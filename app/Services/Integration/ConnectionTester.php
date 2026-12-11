<?php

namespace App\Services\Integration;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tes koneksi ke sistem lain. Tidak pernah melempar exception dan tidak pernah
 * menyertakan token / API key di pesan hasil.
 */
class ConnectionTester
{
    /**
     * @param  array<string, mixed>  $values  nilai field koneksi (sudah di-cast)
     * @return array{ok: bool, message: string}
     */
    public function test(string $service, array $values): array
    {
        return match ($service) {
            'whatsapp' => $this->whatsapp($values),
            'telegram' => $this->telegram($values),
            'duitku' => $this->duitku($values),
            default => $this->fail('Koneksi tidak dikenal.'),
        };
    }

    /** @return array{ok: bool, message: string} */
    private function whatsapp(array $values): array
    {
        if (($values['driver'] ?? 'log') !== 'fonnte') {
            return $this->ok('Mode log: pesan WhatsApp hanya dicatat di laravel.log, tidak dikirim.');
        }

        $token = (string) ($values['fonnte_token'] ?? '');
        if ($token === '') {
            return $this->fail('Token Fonnte belum diisi.');
        }

        $sendUrl = (string) ($values['fonnte_url'] ?: 'https://api.fonnte.com/send');
        $deviceUrl = preg_match('#/send/?$#', $sendUrl) ? preg_replace('#/send/?$#', '/device', $sendUrl) : 'https://api.fonnte.com/device';

        try {
            $response = Http::acceptJson()->connectTimeout(5)->timeout(10)
                ->withHeaders(['Authorization' => $token])
                ->post($deviceUrl);
        } catch (Throwable $e) {
            return $this->fail('Fonnte tidak dapat dihubungi ('.$this->short($e).').');
        }

        if ($response->json('status') === true) {
            $device = trim((string) $response->json('device').' '.($response->json('device_status') ? '('.$response->json('device_status').')' : ''));

            return $this->ok('Token Fonnte diterima'.($device !== '' ? ': perangkat '.$device : '').'.');
        }

        return $this->fail('Fonnte menolak: '.Str::limit((string) ($response->json('reason') ?? 'HTTP '.$response->status()), 150));
    }

    /** @return array{ok: bool, message: string} */
    private function telegram(array $values): array
    {
        if (($values['driver'] ?? 'log') !== 'telegram') {
            return $this->ok('Mode log: pesan Telegram hanya dicatat di laravel.log, tidak dikirim.');
        }

        $token = (string) ($values['bot_token'] ?? '');
        if ($token === '') {
            return $this->fail('Token bot belum diisi.');
        }

        try {
            $response = Http::acceptJson()->connectTimeout(5)->timeout(10)
                ->get('https://api.telegram.org/bot'.$token.'/getMe');
        } catch (Throwable) {
            // Pesan exception bisa memuat URL berisi token → jangan ditampilkan.
            return $this->fail('Telegram tidak dapat dihubungi dari server ini.');
        }

        if ($response->json('ok') === true) {
            return $this->ok('Token bot diterima: @'.$response->json('result.username').'.');
        }

        return $this->fail('Telegram menolak token bot: '.Str::limit((string) ($response->json('description') ?? 'HTTP '.$response->status()), 150));
    }

    /**
     * Duitku: cek status transaksi uji yang tidak ada. HTTP 401 = kredensial ditolak;
     * jawaban lain = server Duitku terjangkau.
     *
     * @return array{ok: bool, message: string}
     */
    private function duitku(array $values): array
    {
        $merchant = (string) ($values['merchant_code'] ?? '');
        $apiKey = (string) ($values['api_key'] ?? '');

        if ($merchant === '' || $apiKey === '') {
            return $this->fail('Merchant code dan API key wajib diisi.');
        }

        $sandbox = (bool) ($values['sandbox'] ?? true);
        $url = $sandbox
            ? 'https://sandbox.duitku.com/webapi/api/merchant/transactionStatus'
            : 'https://passport.duitku.com/webapi/api/merchant/transactionStatus';
        $orderId = 'TESTKONEKSI'.now()->format('YmdHis');

        try {
            $response = Http::acceptJson()->asJson()->connectTimeout(5)->timeout(max(1, min((int) ($values['timeout'] ?? 15), 20)))
                ->post($url, [
                    'merchantCode' => $merchant,
                    'merchantOrderId' => $orderId,
                    'signature' => hash_hmac('sha256', $merchant.$orderId, $apiKey),
                ]);
        } catch (Throwable $e) {
            return $this->fail('Duitku tidak dapat dihubungi ('.$this->short($e).').');
        }

        $mode = $sandbox ? 'sandbox' : 'produksi';
        $status = $response->status();

        if (in_array($status, [401, 403], true)) {
            return $this->fail("Duitku ({$mode}) menolak merchant code / API key (HTTP {$status}).");
        }

        if ($response->serverError()) {
            return $this->fail("Duitku ({$mode}) sedang error (HTTP {$status}).");
        }

        $note = $response->json('Message') ?? $response->json('statusMessage');

        return $this->ok("Server Duitku {$mode} terjangkau (HTTP {$status})".($note ? ': '.Str::limit((string) $note, 120) : '').'. Kredensial diverifikasi penuh saat transaksi pertama.');
    }

    /** @return array{ok: true, message: string} */
    private function ok(string $message): array
    {
        return ['ok' => true, 'message' => $message];
    }

    /** @return array{ok: false, message: string} */
    private function fail(string $message): array
    {
        return ['ok' => false, 'message' => $message];
    }

    private function short(Throwable $e): string
    {
        return Str::limit(preg_replace('/\s+/', ' ', $e->getMessage()) ?? '', 120);
    }
}
