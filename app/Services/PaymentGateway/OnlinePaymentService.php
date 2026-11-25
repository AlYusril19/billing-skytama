<?php

namespace App\Services\PaymentGateway;

use App\Models\Billing;
use App\Models\OnlinePayment;
use App\Services\Audit\AuditLogger;
use App\Services\Notification\BillingNotifier;
use App\Services\Notification\NotificationSettings;
use App\Services\Payment\PaymentService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/**
 * Pembayaran online tagihan lewat Duitku.
 *
 * Alur:
 * 1. Link publik aplikasi (signed URL, tetap berlaku) dikirim ke pelanggan.
 * 2. Pelanggan klik "Bayar" → checkoutUrl() memakai ulang invoice Duitku yang masih
 *    berlaku atau membuat invoice baru sebesar sisa tagihan → redirect ke halaman Duitku.
 * 3. Duitku mengirim callback → handleCallback() memverifikasi signature & nominal,
 *    lalu settle() mencatat pembayaran lewat PaymentService (sekali saja / idempoten).
 *
 * Status di aplikasi hanya diubah oleh callback terverifikasi atau API cek status
 * Duitku — tidak pernah dari parameter return URL.
 */
class OnlinePaymentService
{
    public function __construct(
        private DuitkuClient $duitku,
        private PaymentService $payments,
        private AuditLogger $audit,
        private NotificationSettings $settings,
    ) {}

    public function enabled(): bool
    {
        return $this->duitku->enabled();
    }

    /** Link halaman bayar untuk pelanggan (aman dibagikan; tidak bisa ditebak). */
    public function publicUrl(Billing $billing): string
    {
        return URL::signedRoute('pay.show', ['billing' => $billing->invoice_number]);
    }

    /** Link publik bila tagihan masih bisa dibayar online, selain itu null. */
    public function publicUrlIfPayable(Billing $billing): ?string
    {
        return $this->enabled() && $this->payable($billing) ? $this->publicUrl($billing) : null;
    }

    public function payable(Billing $billing): bool
    {
        return $billing->status === Billing::STATUS_UNPAID && $this->amountFor($billing) > 0;
    }

    /** Nominal yang ditagihkan online (Duitku menerima bilangan bulat rupiah). */
    public function amountFor(Billing $billing): int
    {
        return (int) ceil($billing->outstandingAmount());
    }

    /**
     * URL halaman pembayaran Duitku untuk tagihan ini.
     *
     * @throws DomainException tagihan tidak bisa dibayar / gateway nonaktif
     * @throws DuitkuException Duitku menolak / tidak dapat dihubungi
     */
    public function checkoutUrl(Billing $billing, ?int $userId = null): OnlinePayment
    {
        if (! $this->enabled()) {
            throw new DomainException('Pembayaran online belum diaktifkan.');
        }

        $billing->loadMissing(['customer', 'billingPeriod']);

        if (! $this->payable($billing)) {
            throw new DomainException('Tagihan ini sudah lunas atau tidak dapat dibayar online.');
        }

        $amount = $this->amountFor($billing);

        // Pakai ulang invoice yang masih berlaku dengan nominal sama.
        $existing = OnlinePayment::query()
            ->where('billing_id', $billing->id)
            ->where('status', OnlinePayment::STATUS_PENDING)
            ->latest('id')
            ->get();

        foreach ($existing as $online) {
            if ($online->isUsable() && (int) $online->amount === $amount) {
                return $online;
            }

            // Nominal berubah / kedaluwarsa: invoice lama tidak dipakai lagi.
            if ($online->expires_at?->isPast()) {
                $online->update(['status' => OnlinePayment::STATUS_EXPIRED]);
            }
        }

        $orderId = $this->nextOrderId($billing);
        $expiry = max(5, (int) config('services.duitku.expiry_minutes', 1440));
        $customer = $billing->customer;

        $result = $this->duitku->createInvoice([
            'amount' => $amount,
            'merchant_order_id' => $orderId,
            'product_details' => $this->productDetails($billing),
            'email' => $customer?->email ?: $this->fallbackEmail(),
            'customer_name' => $customer?->name ?? $billing->customer_name,
            'phone' => $customer?->phone,
            'callback_url' => route('payments.duitku.callback'),
            'return_url' => URL::signedRoute('pay.return', ['billing' => $billing->invoice_number]),
            'expiry_minutes' => $expiry,
        ]);

        $online = OnlinePayment::create([
            'billing_id' => $billing->id,
            'customer_id' => $billing->customer_id,
            'gateway' => 'duitku',
            'merchant_order_id' => $orderId,
            'reference' => $result['reference'],
            'amount' => $amount,
            'payment_url' => $result['payment_url'],
            'status' => OnlinePayment::STATUS_PENDING,
            'expires_at' => now()->addMinutes($expiry),
            'created_by' => $userId,
        ]);

        $this->audit->record('payment.link_created', 'payments', $online, null, [
            'merchant_order_id' => $orderId,
            'amount' => $amount,
            'expires_at' => $online->expires_at,
        ], $billing->invoice_number);

        return $online;
    }

    /**
     * Proses callback Duitku. Mengembalikan [kode HTTP, pesan].
     *
     * @return array{0: int, 1: string}
     */
    public function handleCallback(array $payload, ?string $ip): array
    {
        if (! $this->duitku->allowedCallbackIp($ip)) {
            Log::warning('Callback Duitku dari IP tidak dikenal', ['ip' => $ip]);

            return [403, 'IP tidak diizinkan'];
        }

        if (! $this->duitku->validCallbackSignature($payload)) {
            Log::warning('Callback Duitku dengan signature tidak valid', [
                'ip' => $ip,
                'merchantOrderId' => $payload['merchantOrderId'] ?? null,
            ]);

            return [403, 'Signature tidak valid'];
        }

        $online = OnlinePayment::where('merchant_order_id', (string) ($payload['merchantOrderId'] ?? ''))->first();

        if (! $online) {
            return [404, 'Transaksi tidak ditemukan'];
        }

        if ((int) round((float) ($payload['amount'] ?? 0)) !== (int) $online->amount) {
            Log::warning('Callback Duitku dengan nominal berbeda', [
                'merchantOrderId' => $online->merchant_order_id,
                'amount' => $payload['amount'] ?? null,
                'expected' => $online->amount,
            ]);

            return [400, 'Nominal tidak sesuai'];
        }

        $info = [
            'reference' => $payload['reference'] ?? null,
            'payment_code' => $payload['paymentCode'] ?? null,
            'payload' => $this->safePayload($payload),
        ];

        if (($payload['resultCode'] ?? null) === '00') {
            $this->settle($online, $info);
        } else {
            $this->markFailed($online, $info);
        }

        return [200, 'OK'];
    }

    /**
     * Sinkronkan satu transaksi dengan API cek status Duitku (dipakai halaman
     * kembali, tombol "Cek Status", dan perintah sinkronisasi terjadwal).
     */
    public function refresh(OnlinePayment $online): OnlinePayment
    {
        if ($online->status !== OnlinePayment::STATUS_PENDING) {
            return $online;
        }

        $result = $this->duitku->checkStatus($online->merchant_order_id);
        $online->update(['last_checked_at' => now()]);

        $info = [
            'reference' => $result['reference'],
            'fee' => $result['fee'],
            'payload' => ['source' => 'check_status', 'statusMessage' => $result['message']],
        ];

        if ($result['status'] === 'paid'
            && ($result['amount'] === null || (int) round((float) $result['amount']) === (int) $online->amount)) {
            return $this->settle($online, $info);
        }

        if ($result['status'] === 'failed') {
            return $this->markFailed($online, $info, $online->expires_at?->isPast() ? OnlinePayment::STATUS_EXPIRED : OnlinePayment::STATUS_FAILED);
        }

        return $online->fresh();
    }

    /**
     * Cek transaksi pending yang belum mendapat callback (perintah terjadwal).
     * Dibatasi jumlahnya karena Duitku membatasi frekuensi API cek status.
     *
     * @return array{checked: int, paid: int}
     */
    public function syncPending(int $limit = 20): array
    {
        $result = ['checked' => 0, 'paid' => 0];

        if (! $this->enabled()) {
            return $result;
        }

        $candidates = OnlinePayment::query()
            ->where('status', OnlinePayment::STATUS_PENDING)
            ->where('created_at', '<=', now()->subMinutes(10))
            ->where(fn ($q) => $q->whereNull('last_checked_at')->orWhere('last_checked_at', '<=', now()->subMinutes(30)))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', now()->subDay()))
            ->orderBy('last_checked_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($candidates as $online) {
            try {
                $result['checked']++;
                $result['paid'] += $this->refresh($online)->status === OnlinePayment::STATUS_PAID ? 1 : 0;
            } catch (DuitkuException $e) {
                Log::warning('Sinkronisasi Duitku gagal', ['merchantOrderId' => $online->merchant_order_id, 'error' => $e->getMessage()]);
                break; // jangan terus memukul API yang sedang menolak
            }
        }

        // Invoice yang sudah lewat masa berlaku > 1 hari dan tidak pernah dibayar.
        OnlinePayment::query()
            ->where('status', OnlinePayment::STATUS_PENDING)
            ->where('expires_at', '<', now()->subDay())
            ->update(['status' => OnlinePayment::STATUS_EXPIRED, 'updated_at' => now()]);

        return $result;
    }

    /**
     * Catat pembayaran online yang sukses ke tagihan. Idempoten: hanya proses
     * pertama yang berhasil "mengklaim" transaksi yang mencatat pembayaran.
     */
    public function settle(OnlinePayment $online, array $info): OnlinePayment
    {
        $claimed = OnlinePayment::query()
            ->whereKey($online->getKey())
            ->where('status', '!=', OnlinePayment::STATUS_PAID)
            ->update(array_filter([
                'status' => OnlinePayment::STATUS_PAID,
                'paid_at' => now(),
                'reference' => $info['reference'] ?? null,
                'payment_code' => $info['payment_code'] ?? null,
                'fee' => isset($info['fee']) && is_numeric($info['fee']) ? $info['fee'] : null,
                'callback_payload' => isset($info['payload']) ? json_encode($info['payload']) : null,
                'updated_at' => now(),
            ], fn ($value) => $value !== null));

        $online->refresh();

        if ($claimed === 0) {
            return $online; // sudah diproses sebelumnya (callback ulang)
        }

        $billing = $online->billing;
        $remaining = $billing ? $billing->outstandingAmount() : 0.0;
        $amount = (float) $online->amount;
        $review = null;

        if (! $billing || $billing->status !== Billing::STATUS_UNPAID || $remaining <= 0) {
            $review = 'Pembayaran online diterima tetapi tagihan sudah lunas/dibatalkan. Perlu refund atau dialihkan.';
        } else {
            $record = min($amount, $remaining);

            try {
                $payment = $this->payments->record($billing, [
                    'amount' => $record,
                    'payment_date' => today()->toDateString(),
                    'payment_method' => 'duitku',
                    'reference_number' => $online->reference ?: $online->merchant_order_id,
                    'notes' => 'Duitku '.$online->paymentCodeLabel().' · '.$online->merchant_order_id,
                ], $online->created_by);

                $online->update(['payment_id' => $payment->id]);

                if ($amount - $record >= 1) {
                    $review = 'Kelebihan bayar Rp '.number_format($amount - $record, 0, ',', '.').' (tagihan sudah dibayar sebagian sebelumnya).';
                }
            } catch (ValidationException $e) {
                $review = 'Pembayaran online diterima tetapi gagal dicatat: '.collect($e->errors())->flatten()->first();
            }
        }

        if ($review) {
            $online->update(['needs_review' => true, 'review_note' => mb_substr($review, 0, 255)]);
            rescue(fn () => app(BillingNotifier::class)->onlinePaymentNeedsReview($online));
        }

        $this->audit->record('payment.online_paid', 'payments', $online, ['status' => 'pending'], [
            'status' => 'paid',
            'amount' => $amount,
            'payment_code' => $online->payment_code,
            'reference' => $online->reference,
            'needs_review' => (bool) $review,
        ], $billing?->invoice_number, array_filter(['review_note' => $review]));

        return $online->fresh();
    }

    private function markFailed(OnlinePayment $online, array $info, string $status = OnlinePayment::STATUS_FAILED): OnlinePayment
    {
        OnlinePayment::query()
            ->whereKey($online->getKey())
            ->where('status', OnlinePayment::STATUS_PENDING)
            ->update(array_filter([
                'status' => $status,
                'reference' => $info['reference'] ?? null,
                'payment_code' => $info['payment_code'] ?? null,
                'callback_payload' => isset($info['payload']) ? json_encode($info['payload']) : null,
                'updated_at' => now(),
            ], fn ($value) => $value !== null));

        return $online->fresh();
    }

    private function nextOrderId(Billing $billing): string
    {
        $attempt = OnlinePayment::where('billing_id', $billing->id)->count() + 1;

        do {
            $orderId = mb_substr($billing->invoice_number, 0, 40).'-'.$attempt++;
        } while (OnlinePayment::where('merchant_order_id', $orderId)->exists());

        return $orderId;
    }

    private function productDetails(Billing $billing): string
    {
        $period = $billing->billingPeriod
            ? Carbon::create($billing->billingPeriod->year, $billing->billingPeriod->month, 1)->translatedFormat('F Y')
            : '';
        $company = $this->settings->company('company_short_name') ?: $this->settings->company('company_name', config('app.name'));

        return trim("Tagihan internet {$billing->invoice_number} {$period} - {$company}");
    }

    private function fallbackEmail(): string
    {
        $email = $this->settings->company('company_email');

        return filter_var($email, FILTER_VALIDATE_EMAIL)
            ? $email
            : 'pelanggan@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'example.com');
    }

    /** Simpan payload callback tanpa signature. */
    private function safePayload(array $payload): array
    {
        return array_intersect_key($payload, array_flip([
            'merchantCode', 'amount', 'merchantOrderId', 'paymentCode', 'resultCode', 'reference',
            'publisherOrderId', 'settlementDate', 'issuerCode',
        ]));
    }
}
