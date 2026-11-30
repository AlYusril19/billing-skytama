<?php

namespace App\Services\PaymentGateway;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Client API Duitku (POP Create Invoice, Check Transaction, verifikasi callback).
 *
 * Sesuai dokumentasi resmi (docs.duitku.com, signature HMAC-SHA256 sejak April 2026):
 * - Create Invoice : header x-duitku-signature = HMAC_SHA256(merchantCode + timestamp, apiKey),
 *                    x-duitku-timestamp = UNIX ms, x-duitku-merchantcode.
 * - Callback       : signature = HMAC_SHA256(merchantCode + amount + merchantOrderId, apiKey).
 * - Check status   : signature = HMAC_SHA256(merchantCode + merchantOrderId, apiKey);
 *                    statusCode 00 = sukses, 01 = proses, 02 = gagal/kedaluwarsa.
 *
 * API key tidak pernah ditulis ke log.
 */
class DuitkuClient implements PaymentGatewayClient
{
    public function name(): string
    {
        return 'duitku';
    }

    public function enabled(): bool
    {
        return (bool) config('services.duitku.enabled')
            && filled(config('services.duitku.merchant_code'))
            && filled(config('services.duitku.api_key'));
    }

    public function sandbox(): bool
    {
        return (bool) config('services.duitku.sandbox', true);
    }

    public function merchantCode(): string
    {
        return (string) config('services.duitku.merchant_code');
    }

    /**
     * Buat invoice (Duitku POP). Pelanggan memilih metode bayar di halaman Duitku.
     *
     * @param  array{amount: int, merchant_order_id: string, product_details: string, email: string, customer_name: string, phone: ?string, callback_url: string, return_url: string, expiry_minutes: int}  $data
     * @return array{reference: string, payment_url: string}
     *
     * @throws DuitkuException
     */
    public function createInvoice(array $data): array
    {
        $timestamp = (string) (int) round(microtime(true) * 1000);
        $url = $this->sandbox()
            ? 'https://api-sandbox.duitku.com/api/merchant/createInvoice'
            : 'https://api-prod.duitku.com/api/merchant/createInvoice';

        $payload = array_filter([
            'paymentAmount' => $data['amount'],
            'merchantOrderId' => $data['merchant_order_id'],
            'productDetails' => mb_substr($data['product_details'], 0, 255),
            'email' => $data['email'],
            'customerVaName' => mb_substr($data['customer_name'], 0, 20),
            'phoneNumber' => $data['phone'] ?? null,
            'itemDetails' => [[
                'name' => mb_substr($data['product_details'], 0, 50),
                'price' => $data['amount'],
                'quantity' => 1,
            ]],
            'callbackUrl' => $data['callback_url'],
            'returnUrl' => $data['return_url'],
            'expiryPeriod' => $data['expiry_minutes'],
        ], fn ($value) => $value !== null && $value !== '');

        try {
            $response = $this->http()
                ->withHeaders([
                    'x-duitku-signature' => $this->sign($this->merchantCode().$timestamp),
                    'x-duitku-timestamp' => $timestamp,
                    'x-duitku-merchantcode' => $this->merchantCode(),
                ])
                ->post($url, $payload);
        } catch (ConnectionException $e) {
            throw new DuitkuException('Duitku tidak dapat dihubungi. Coba lagi beberapa saat lagi.', previous: $e);
        }

        if (! $response->successful() || $response->json('statusCode') !== '00' || ! $response->json('paymentUrl')) {
            Log::warning('Duitku createInvoice ditolak', [
                'merchant_order_id' => $data['merchant_order_id'],
                'http_status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 500),
            ]);

            throw new DuitkuException('Duitku menolak pembuatan invoice: '
                .($response->json('statusMessage') ?? $response->json('Message') ?? 'HTTP '.$response->status()));
        }

        return [
            'reference' => (string) $response->json('reference'),
            'payment_url' => (string) $response->json('paymentUrl'),
        ];
    }

    /**
     * Cek status transaksi di Duitku. Jangan dipanggil berulang-ulang (dibatasi Duitku).
     *
     * @return array{status: string, reference: ?string, amount: ?string, fee: ?string, message: ?string}
     *                                                                                                    status: paid | pending | failed
     *
     * @throws DuitkuException
     */
    public function checkStatus(string $merchantOrderId): array
    {
        $url = $this->sandbox()
            ? 'https://sandbox.duitku.com/webapi/api/merchant/transactionStatus'
            : 'https://passport.duitku.com/webapi/api/merchant/transactionStatus';

        try {
            $response = $this->http()->post($url, [
                'merchantCode' => $this->merchantCode(),
                'merchantOrderId' => $merchantOrderId,
                'signature' => $this->sign($this->merchantCode().$merchantOrderId),
            ]);
        } catch (ConnectionException $e) {
            throw new DuitkuException('Duitku tidak dapat dihubungi. Coba lagi beberapa saat lagi.', previous: $e);
        }

        if (! $response->successful()) {
            throw new DuitkuException('Gagal cek status Duitku (HTTP '.$response->status().').');
        }

        return [
            'status' => match ((string) $response->json('statusCode')) {
                '00' => 'paid',
                '02' => 'failed',
                default => 'pending',
            },
            'reference' => $response->json('reference'),
            'amount' => $response->json('amount') !== null ? (string) $response->json('amount') : null,
            'fee' => $response->json('fee') !== null ? (string) $response->json('fee') : null,
            'message' => $response->json('statusMessage'),
        ];
    }

    /** Verifikasi signature callback (HMAC-SHA256, perbandingan aman waktu). */
    public function validCallbackSignature(array $payload): bool
    {
        $signature = (string) ($payload['signature'] ?? '');
        $expected = $this->sign(
            ($payload['merchantCode'] ?? '').($payload['amount'] ?? '').($payload['merchantOrderId'] ?? '')
        );

        return $signature !== ''
            && hash_equals($expected, strtolower($signature))
            && hash_equals($this->merchantCode(), (string) ($payload['merchantCode'] ?? ''));
    }

    /**
     * Payload callback Duitku (x-www-form-urlencoded) → bentuk umum.
     * resultCode 00 = sukses, 01 = gagal (dokumentasi Duitku).
     */
    public function parseCallback(array $payload): array
    {
        return [
            'order_id' => (string) ($payload['merchantOrderId'] ?? ''),
            'amount' => (float) ($payload['amount'] ?? 0),
            'paid' => ($payload['resultCode'] ?? null) === '00',
            'reference' => isset($payload['reference']) ? (string) $payload['reference'] : null,
            'payment_code' => isset($payload['paymentCode']) ? (string) $payload['paymentCode'] : null,
            'payload' => array_intersect_key($payload, array_flip([
                'merchantCode', 'amount', 'merchantOrderId', 'paymentCode', 'resultCode', 'reference',
                'publisherOrderId', 'settlementDate', 'issuerCode',
            ])),
        ];
    }

    /** Library Duitku POP: checkout.process(reference) membuka halaman bayar Duitku di dalam web. */
    public function checkoutScriptUrl(): ?string
    {
        return $this->sandbox()
            ? 'https://app-sandbox.duitku.com/lib/js/duitku.js'
            : 'https://app-prod.duitku.com/lib/js/duitku.js';
    }

    /** IP pengirim callback termasuk daftar resmi Duitku (bila verifikasi IP aktif). */
    public function allowedCallbackIp(?string $ip): bool
    {
        if (! config('services.duitku.verify_callback_ip')) {
            return true;
        }

        $list = config('services.duitku.callback_ips.'.($this->sandbox() ? 'sandbox' : 'production'), []);

        return $ip !== null && in_array($ip, $list, true);
    }

    public function sign(string $stringToSign): string
    {
        return hash_hmac('sha256', $stringToSign, (string) config('services.duitku.api_key'));
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout((int) config('services.duitku.timeout', 15));
    }
}
