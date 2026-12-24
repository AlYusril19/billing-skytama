<?php

namespace App\Services\PaymentGateway;

use App\Models\Billing;
use App\Models\Customer;
use App\Models\OnlinePayment;
use App\Services\Audit\AuditLogger;
use App\Services\Deposit\DepositService;
use App\Services\Notification\BillingNotifier;
use App\Services\Notification\NotificationSettings;
use App\Services\Notification\PortalNotifier;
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
        private PaymentGatewayClient $gateway,
        private PaymentService $payments,
        private AuditLogger $audit,
        private NotificationSettings $settings,
    ) {}

    public function enabled(): bool
    {
        return $this->gateway->enabled();
    }

    /**
     * Gateway masih mode uji coba (sandbox) padahal aplikasi berjalan di production.
     * Pembayaran sandbox tidak memindahkan uang, jadi tidak boleh sampai ke pelanggan
     * dan tidak boleh melunasi tagihan sungguhan.
     */
    public function testModeInProduction(): bool
    {
        return app()->isProduction() && $this->gateway->enabled() && $this->gateway->sandbox();
    }

    /** Pembayaran online boleh ditawarkan ke pelanggan (link WA, portal, halaman bayar publik). */
    public function customerEnabled(): bool
    {
        return $this->enabled() && ! $this->testModeInProduction();
    }

    /** Untuk pengunjung saat ini: pelanggan ikut customerEnabled(); staf yang login tetap bisa menguji sandbox. */
    public function enabledForVisitor(): bool
    {
        return $this->testModeInProduction() ? auth('web')->check() : $this->enabled();
    }

    /** @throws DomainException */
    private function ensureCheckoutAllowed(?int $userId): void
    {
        if (! $this->enabled()) {
            throw new DomainException('Pembayaran online belum diaktifkan.');
        }

        if ($this->testModeInProduction() && $userId === null && ! auth('web')->check()) {
            throw new DomainException('Pembayaran online belum tersedia. Silakan bayar lewat transfer atau kasir.');
        }
    }

    /** Link halaman bayar untuk pelanggan (aman dibagikan; tidak bisa ditebak). */
    public function publicUrl(Billing $billing): string
    {
        return URL::signedRoute('pay.show', ['billing' => $billing->invoice_number]);
    }

    /** Link publik bila tagihan masih bisa dibayar online, selain itu null. */
    public function publicUrlIfPayable(Billing $billing): ?string
    {
        return $this->customerEnabled() && $this->payable($billing) ? $this->publicUrl($billing) : null;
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
    /**
     * @param  array{source?: string, customer_account_id?: ?int, return_url?: string}  $options
     */
    public function checkoutUrl(Billing $billing, ?int $userId = null, array $options = []): OnlinePayment
    {
        $this->ensureCheckoutAllowed($userId);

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

        $result = $this->gateway->createInvoice([
            'amount' => $amount,
            'merchant_order_id' => $orderId,
            'product_details' => $this->productDetails($billing),
            'email' => $customer?->email ?: $this->fallbackEmail(),
            'customer_name' => $customer?->name ?? $billing->customer_name,
            'phone' => $customer?->phone,
            'callback_url' => route('payments.duitku.callback'),
            'return_url' => $options['return_url'] ?? URL::signedRoute('pay.return', ['billing' => $billing->invoice_number]),
            'expiry_minutes' => $expiry,
        ]);

        $online = OnlinePayment::create([
            'billing_id' => $billing->id,
            'customer_id' => $billing->customer_id,
            'gateway' => $this->gateway->name(),
            'source' => $options['source'] ?? OnlinePayment::SOURCE_ADMIN,
            'customer_account_id' => $options['customer_account_id'] ?? null,
            'merchant_order_id' => $orderId,
            'reference' => $result['reference'],
            'amount' => $amount,
            'payment_url' => $result['payment_url'],
            'status' => OnlinePayment::STATUS_PENDING,
            'is_sandbox' => $this->gateway->sandbox(),
            'expires_at' => now()->addMinutes($expiry),
            'created_by' => $userId,
        ]);

        $this->audit->record('payment.link_created', 'payments', $online, null, [
            'merchant_order_id' => $orderId,
            'amount' => $amount,
            'source' => $online->source,
            'expires_at' => $online->expires_at,
        ], $billing->invoice_number);

        return $online;
    }

    /**
     * Buat invoice Duitku untuk isi saldo deposit (tanpa tagihan). Link Duitku
     * dikirim ke pelanggan; saldo baru bertambah setelah callback / cek status sukses.
     *
     * @throws DomainException gateway nonaktif / layanan bukan milik customer
     * @throws DuitkuException Duitku menolak / tidak dapat dihubungi
     */
    /**
     * @param  array{source?: string, customer_account_id?: ?int, return_url?: string}  $options
     */
    public function depositCheckout(Customer $customer, int $amount, ?int $serviceId = null, ?int $userId = null, array $options = []): OnlinePayment
    {
        $this->ensureCheckoutAllowed($userId);

        if ($serviceId && ! $customer->services()->whereKey($serviceId)->exists()) {
            throw new DomainException('Layanan tidak milik customer ini.');
        }

        if ($blocker = app(DepositService::class)->arrearsBlocker($customer->id)) {
            throw new DomainException($blocker);
        }

        $attempt = OnlinePayment::where('customer_id', $customer->id)->where('purpose', OnlinePayment::PURPOSE_DEPOSIT)->count() + 1;
        do {
            $orderId = 'DEP-'.mb_substr($customer->customer_code, 0, 30).'-'.$attempt++;
        } while (OnlinePayment::where('merchant_order_id', $orderId)->exists());

        $expiry = max(5, (int) config('services.duitku.expiry_minutes', 1440));
        $company = $this->settings->company('company_short_name') ?: $this->settings->company('company_name', config('app.name'));

        $result = $this->gateway->createInvoice([
            'amount' => $amount,
            'merchant_order_id' => $orderId,
            'product_details' => trim("Isi saldo internet {$customer->customer_code} - {$company}"),
            'email' => $customer->email ?: $this->fallbackEmail(),
            'customer_name' => $customer->name,
            'phone' => $customer->phone,
            'callback_url' => route('payments.duitku.callback'),
            'return_url' => $options['return_url'] ?? URL::signedRoute('pay.topup.return', ['order' => $orderId]),
            'expiry_minutes' => $expiry,
        ]);

        $online = OnlinePayment::create([
            'billing_id' => null,
            'customer_id' => $customer->id,
            'customer_service_id' => $serviceId,
            'customer_account_id' => $options['customer_account_id'] ?? null,
            'gateway' => $this->gateway->name(),
            'purpose' => OnlinePayment::PURPOSE_DEPOSIT,
            'source' => $options['source'] ?? OnlinePayment::SOURCE_ADMIN,
            'merchant_order_id' => $orderId,
            'reference' => $result['reference'],
            'amount' => $amount,
            'payment_url' => $result['payment_url'],
            'status' => OnlinePayment::STATUS_PENDING,
            'is_sandbox' => $this->gateway->sandbox(),
            'expires_at' => now()->addMinutes($expiry),
            'created_by' => $userId,
        ]);

        $this->audit->record('payment.link_created', 'payments', $online, null, [
            'purpose' => 'deposit',
            'merchant_order_id' => $orderId,
            'amount' => $amount,
            'customer_service_id' => $serviceId,
            'expires_at' => $online->expires_at,
        ], 'Isi saldo '.$customer->name);

        return $online;
    }

    /**
     * Proses callback Duitku. Mengembalikan [kode HTTP, pesan].
     *
     * @return array{0: int, 1: string}
     */
    public function handleCallback(array $payload, ?string $ip): array
    {
        $gateway = $this->gateway->name();

        if (! $this->gateway->allowedCallbackIp($ip)) {
            Log::warning("Callback {$gateway} dari IP tidak dikenal", ['ip' => $ip]);
            $this->auditCallbackRejected('ip_not_allowed', $payload);

            return [403, 'IP tidak diizinkan'];
        }

        if (! $this->gateway->validCallbackSignature($payload)) {
            Log::warning("Callback {$gateway} dengan signature tidak valid", [
                'ip' => $ip,
                'merchantOrderId' => $payload['merchantOrderId'] ?? null,
            ]);
            $this->auditCallbackRejected('invalid_signature', $payload);

            return [403, 'Signature tidak valid'];
        }

        // Hanya payload yang sudah terverifikasi yang dinormalisasi & dipercaya.
        $callback = $this->gateway->parseCallback($payload);
        $online = $callback['order_id'] !== ''
            ? OnlinePayment::where('merchant_order_id', $callback['order_id'])->first()
            : null;

        if (! $online) {
            $this->auditCallbackRejected('unknown_order', $payload);

            return [404, 'Transaksi tidak ditemukan'];
        }

        if ((int) round($callback['amount']) !== (int) round((float) $online->amount)) {
            Log::warning("Callback {$gateway} dengan nominal berbeda", [
                'merchantOrderId' => $online->merchant_order_id,
                'amount' => $callback['amount'],
                'expected' => $online->amount,
            ]);
            $this->auditCallbackRejected('amount_mismatch', $payload, $online);

            return [400, 'Nominal tidak sesuai'];
        }

        $this->audit->record('payment.callback_received', 'payments', $online, null, null, $online->merchant_order_id, [
            'gateway' => $gateway,
            'result' => $callback['paid'] ? 'paid' : 'failed',
            'status_before' => $online->status,
            'reference' => $callback['reference'],
            'payment_code' => $callback['payment_code'],
            'late' => $online->status !== OnlinePayment::STATUS_PENDING,
        ]);

        $info = [
            'reference' => $callback['reference'],
            'payment_code' => $callback['payment_code'],
            'payload' => $callback['payload'],
        ];

        if ($callback['paid']) {
            // Callback terlambat (transaksi sudah ditandai expired/failed) tetap dicatat:
            // uangnya benar-benar sudah diterima gateway.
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

        $result = $this->gateway->checkStatus($online->merchant_order_id);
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
        // Biaya admin hanya ada bila status diambil dari API cek status (callback tidak membawanya);
        // sisanya diisi perintah payments:sync-gateway-fees.
        $feeAttributes = isset($info['fee']) && is_numeric($info['fee'])
            ? GatewayFeeService::feeAttributes((float) $online->amount, (float) $info['fee'], OnlinePayment::FEE_SOURCE_GATEWAY)
            : [];

        $claimed = OnlinePayment::query()
            ->whereKey($online->getKey())
            ->where('status', '!=', OnlinePayment::STATUS_PAID)
            ->update(array_filter([
                'status' => OnlinePayment::STATUS_PAID,
                'paid_at' => now(),
                'is_sandbox' => $online->is_sandbox ?? $this->gateway->sandbox(),
                'reference' => $info['reference'] ?? null,
                'payment_code' => $info['payment_code'] ?? null,
                'settlement_date' => GatewayFeeService::settlementDateFrom($info['payload'] ?? null),
                'callback_payload' => isset($info['payload']) ? json_encode($info['payload']) : null,
                'updated_at' => now(),
            ] + $feeAttributes, fn ($value) => $value !== null));

        $online->refresh();

        if ($claimed === 0) {
            // Sudah diproses sebelumnya (callback ulang / lunas lewat cek status): lengkapi data finance saja.
            $settlement = GatewayFeeService::settlementDateFrom($info['payload'] ?? null);
            $fill = array_filter([
                'settlement_date' => $online->settlement_date === null ? $settlement : null,
            ]) + ($online->fee === null ? $feeAttributes : []);

            if ($fill !== []) {
                $online->update($fill);
            }

            return $online;
        }

        if ($this->testModeInProduction()) {
            $online->update(['needs_review' => true, 'review_note' => 'Transaksi uji (sandbox Duitku): tidak ada uang masuk, tidak dicatat sebagai pembayaran.']);
            $this->audit->record('payment.online_sandbox_ignored', 'payments', $online, null, null, $online->merchant_order_id, [
                'amount' => (float) $online->amount,
            ]);

            return $online;
        }

        if ($online->isDepositTopup()) {
            return $this->settleDepositTopup($online);
        }

        $billing = $online->billing;
        $remaining = $billing ? $billing->outstandingAmount() : 0.0;
        $amount = (float) $online->amount;
        $review = null;

        if (! $billing) {
            $review = 'Pembayaran online diterima tetapi tagihan tidak ditemukan. Perlu refund atau dialihkan.';
        } elseif ($billing->status !== Billing::STATUS_UNPAID || $remaining <= 0) {
            // Tagihan sudah lunas / dibatalkan: melunasi tagihan lain dulu, sisanya saldo deposit.
            $review = 'Tagihan sudah lunas/dibatalkan; Rp '.number_format($amount, 0, ',', '.').' '
                .$this->routeExcess($online, $billing->customer_id, $billing, $amount, null, $billing->customer_service_id);
        } else {
            $record = min($amount, $remaining);

            try {
                $payment = $this->payments->record($billing, [
                    'amount' => $record,
                    'payment_date' => today()->toDateString(),
                    'payment_method' => 'duitku',
                    'reference_number' => $online->reference ?: $online->merchant_order_id,
                    'notes' => 'Duitku '.$online->paymentCodeLabel().' · '.$online->merchant_order_id,
                    'online_payment_id' => $online->id,
                ], $online->created_by);

                $online->update(['payment_id' => $payment->id]);

                if ($amount - $record >= 1) {
                    $review = 'Kelebihan bayar Rp '.number_format($amount - $record, 0, ',', '.').' '
                        .$this->routeExcess($online, $billing->customer_id, $billing, round($amount - $record, 2), $payment->id, $billing->customer_service_id);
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

    /** Top-up saldo sukses → deposit (sekali saja: kunci idempotensi per transaksi). */
    private function settleDepositTopup(OnlinePayment $online): OnlinePayment
    {
        $customer = $online->customer;
        $review = null;

        if (! $customer) {
            $review = 'Isi saldo online diterima tetapi customer tidak ditemukan. Perlu refund manual.';
        } elseif (app(DepositService::class)->arrearsBlocker($customer->id)) {
            // Tagihan baru muncul setelah link dibuat: uangnya melunasi tagihan itu dulu
            // (pembayaran biasa + bukti bayar), sisanya baru menjadi saldo.
            $review = 'Isi saldo diterima saat ada tunggakan; Rp '.number_format((float) $online->amount, 0, ',', '.').' '
                .$this->routeExcess($online, $customer->id, null, (float) $online->amount, null, $online->customer_service_id);
        } else {
            $deposit = app(DepositService::class)->record($customer, [
                'amount' => (float) $online->amount,
                'received_date' => today()->toDateString(),
                'payment_method' => 'duitku',
                'reference_number' => $online->reference ?: $online->merchant_order_id,
                'customer_service_id' => $online->customer_service_id,
                'source' => 'online',
                'online_payment_id' => $online->id,
                'notes' => 'Isi saldo Duitku '.$online->paymentCodeLabel().' · '.$online->merchant_order_id,
                'idempotency_key' => 'online:'.$online->id,
            ], $online->created_by);
            // Rincian transaksi baru lengkap di sini: API finance (diubah_sejak) harus mengirimnya ulang.
            $online->touch();
        }

        if ($review) {
            $online->update(['needs_review' => true, 'review_note' => $review]);
            rescue(fn () => app(BillingNotifier::class)->onlinePaymentNeedsReview($online));
        }

        $this->audit->record('payment.online_paid', 'payments', $online, ['status' => 'pending'], [
            'status' => 'paid',
            'purpose' => 'deposit',
            'amount' => (float) $online->amount,
            'payment_code' => $online->payment_code,
            'reference' => $online->reference,
            'deposit_number' => isset($deposit) ? $deposit->deposit_number : null,
        ], 'Isi saldo '.($customer?->name ?? ''));

        return $online->fresh();
    }

    /**
     * Uang online yang tidak (seluruhnya) masuk ke tagihannya: melunasi tagihan lain
     * customer dulu (jatuh tempo terlama, bukti bayar per tagihan), sisanya saldo deposit.
     *
     * @return string keterangan untuk review_note
     */
    private function routeExcess(OnlinePayment $online, int $customerId, ?Billing $billing, float $amount, ?int $paymentId, ?int $serviceId): string
    {
        return DB::transaction(function () use ($online, $customerId, $billing, $amount, $paymentId, $serviceId) {
            [$others, $left] = $this->payments->payOtherBillings($customerId, $billing?->id, $amount, [
                'payment_date' => today()->toDateString(),
                'payment_method' => 'duitku',
                'reference_number' => $online->reference ?: $online->merchant_order_id,
                'online_payment_id' => $online->id,
            ], $online->created_by, 'Duitku '.$online->merchant_order_id.' (kelebihan)');

            $parts = array_map(fn ($o) => $o['invoice_number'].' Rp '.number_format($o['amount'], 0, ',', '.'), $others);

            if ($left > 0) {
                $deposit = app(DepositService::class)->record(Customer::withTrashed()->findOrFail($customerId), [
                    'amount' => $left,
                    'received_date' => today()->toDateString(),
                    'payment_method' => 'duitku',
                    'reference_number' => $online->reference ?: $online->merchant_order_id,
                    'customer_service_id' => $serviceId,
                    'source' => 'online',
                    'online_payment_id' => $online->id,
                    'payment_id' => $paymentId,
                    'billing_id' => $billing?->id,
                    'notes' => 'Duitku '.$online->merchant_order_id,
                    'idempotency_key' => 'online:'.$online->id,
                ], $online->created_by);
                $parts[] = 'saldo '.$deposit->deposit_number.' Rp '.number_format($left, 0, ',', '.');
            }

            return 'dipakai untuk: '.implode(', ', $parts).'.';
        });
    }

    /**
     * Pending → gagal/kedaluwarsa. Tidak pernah membuat Payment; transaksi yang sudah
     * dibayar tidak bisa turun status (callback gagal yang terlambat diabaikan).
     */
    private function markFailed(OnlinePayment $online, array $info, string $status = OnlinePayment::STATUS_FAILED): OnlinePayment
    {
        $changed = OnlinePayment::query()
            ->whereKey($online->getKey())
            ->where('status', OnlinePayment::STATUS_PENDING)
            ->update(array_filter([
                'status' => $status,
                'reference' => $info['reference'] ?? null,
                'payment_code' => $info['payment_code'] ?? null,
                'callback_payload' => isset($info['payload']) ? json_encode($info['payload']) : null,
                'updated_at' => now(),
            ], fn ($value) => $value !== null));

        $online = $online->fresh();

        if ($changed > 0) {
            $this->audit->record('payment.online_failed', 'payments', $online, ['status' => 'pending'], ['status' => $status],
                $online->merchant_order_id, ['reference' => $online->reference]);
            rescue(fn () => app(PortalNotifier::class)->paymentUnsuccessful($online), report: false);
        }

        return $online;
    }

    /**
     * Rekonsiliasi status gateway vs Billing (perintah `payments:reconcile-online`).
     *
     * 1. Transaksi failed/expired 3 hari terakhir dicek ulang ke API status gateway:
     *    bila ternyata dibayar (callback hilang), dicatat lewat settle().
     * 2. Transaksi paid tanpa Payment/deposit tercatat & belum ditandai review → ditandai
     *    needs_review agar admin menindaklanjuti (tidak ada Payment yang dibuat otomatis
     *    tanpa bukti dari gateway).
     *
     * @return array{rechecked: int, recovered: int, flagged: int}
     */
    public function reconcile(int $limit = 20): array
    {
        $result = ['rechecked' => 0, 'recovered' => 0, 'flagged' => 0];

        if ($this->enabled()) {
            $candidates = OnlinePayment::query()
                ->whereIn('status', [OnlinePayment::STATUS_FAILED, OnlinePayment::STATUS_EXPIRED])
                ->where('updated_at', '>=', now()->subDays(3))
                ->where(fn ($q) => $q->whereNull('last_checked_at')->orWhere('last_checked_at', '<=', now()->subHours(6)))
                ->orderBy('id')
                ->limit($limit)
                ->get();

            foreach ($candidates as $online) {
                try {
                    $status = $this->gateway->checkStatus($online->merchant_order_id);
                } catch (GatewayException $e) {
                    Log::warning('Rekonsiliasi online gagal', ['merchantOrderId' => $online->merchant_order_id, 'error' => $e->getMessage()]);
                    break;
                }

                $result['rechecked']++;
                $online->update(['last_checked_at' => now()]);

                if ($status['status'] === 'paid'
                    && ($status['amount'] === null || (int) round((float) $status['amount']) === (int) round((float) $online->amount))) {
                    $this->settle($online, [
                        'reference' => $status['reference'],
                        'fee' => $status['fee'],
                        'payload' => ['source' => 'reconcile', 'statusMessage' => $status['message']],
                    ]);
                    $result['recovered']++;
                }
            }
        }

        OnlinePayment::query()
            ->where('status', OnlinePayment::STATUS_PAID)
            ->where('needs_review', false)
            ->whereNull('payment_id')
            ->whereDoesntHave('deposit')
            ->where('paid_at', '<=', now()->subMinutes(10))
            ->each(function (OnlinePayment $online) use (&$result) {
                $online->update(['needs_review' => true, 'review_note' => 'Rekonsiliasi: dibayar di gateway tetapi tidak ada pembayaran/saldo tercatat.']);
                $this->audit->record('payment.reconcile_flagged', 'payments', $online, null, null, $online->merchant_order_id);
                $result['flagged']++;
            });

        return $result;
    }

    /** Callback ditolak: dicatat tanpa signature / data sensitif. */
    private function auditCallbackRejected(string $reason, array $payload, ?OnlinePayment $online = null): void
    {
        $this->audit->record('payment.callback_rejected', 'payments', $online, null, null,
            mb_substr((string) ($payload['merchantOrderId'] ?? '-'), 0, 60), [
                'gateway' => $this->gateway->name(),
                'reason' => $reason,
                'amount' => $payload['amount'] ?? null,
            ]);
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
}
