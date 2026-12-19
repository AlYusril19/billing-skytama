<?php

namespace App\Services\Portal;

use App\Models\Billing;
use App\Models\CustomerAccount;
use App\Models\OnlinePayment;
use App\Services\Audit\AuditLogger;
use App\Services\Notification\PortalNotifier;
use App\Services\PaymentGateway\GatewayException;
use App\Services\PaymentGateway\OnlinePaymentService;
use DomainException;

/**
 * Pembayaran online dari portal. Memakai OnlinePaymentService yang sama dengan admin
 * (satu jalur pencatatan, idempoten). Portal hanya MEMBUAT transaksi; status lunas
 * hanya berubah lewat callback terverifikasi atau API cek status gateway.
 *
 * Kebijakan (dipilih user): pembayaran online dari portal = sisa tagihan penuh.
 */
class PortalPaymentService
{
    public const TOPUP_MIN = 10000;

    public const TOPUP_MAX = 10000000;

    public function __construct(
        private OnlinePaymentService $online,
        private PortalQueryService $query,
        private PortalNotifier $notifier,
        private AuditLogger $audit,
    ) {}

    /**
     * Buat / pakai ulang transaksi untuk tagihan milik pelanggan.
     *
     * @throws DomainException|GatewayException
     */
    public function payBilling(CustomerAccount $account, string $invoiceNumber): OnlinePayment
    {
        $billing = $this->query->billing($account->customer, $invoiceNumber); // 404 bila bukan miliknya

        $online = $this->online->checkoutUrl($billing, null, [
            'source' => OnlinePayment::SOURCE_PORTAL,
            'customer_account_id' => $account->id,
            'return_url' => route('portal.transactions.return'),
        ]);

        $this->audit->record('portal.payment_started', 'portal', $online, null, null, $billing->invoice_number, [
            'merchant_order_id' => $online->merchant_order_id,
            'amount' => (float) $online->amount,
            'reused' => ! $online->wasRecentlyCreated,
        ]);

        if ($online->wasRecentlyCreated) {
            rescue(fn () => $this->notifier->paymentInstructions($online), report: false);
        }

        return $online;
    }

    /**
     * Isi saldo sebelum tagihan terbit. Uang masuk sebagai deposit (penerimaan kas),
     * bukan pelunasan; saldo dialokasikan otomatis saat tagihan dibuat.
     * Ditolak selama masih ada tagihan belum lunas (aturan deposit existing).
     *
     * @throws DomainException|GatewayException
     */
    public function topup(CustomerAccount $account, int $amount): OnlinePayment
    {
        $customer = $account->customer;

        $online = $this->online->depositCheckout($customer, $amount, $customer->service()->value('id'), null, [
            'source' => OnlinePayment::SOURCE_PORTAL,
            'customer_account_id' => $account->id,
            'return_url' => route('portal.transactions.return'),
        ]);

        $this->audit->record('portal.topup_started', 'portal', $online, null, null, $customer->customer_code, [
            'merchant_order_id' => $online->merchant_order_id,
            'amount' => $amount,
        ]);

        rescue(fn () => $this->notifier->paymentInstructions($online), report: false);

        return $online;
    }

    /**
     * Status transaksi terkini. Bila masih pending, cek ke API status gateway
     * (server-to-server) paling sering tiap 30 detik per transaksi.
     */
    public function status(OnlinePayment $online): OnlinePayment
    {
        if ($online->status === OnlinePayment::STATUS_PENDING
            && $online->created_at->lt(now()->subSeconds(15))
            && ($online->last_checked_at === null || $online->last_checked_at->lt(now()->subSeconds(30)))) {
            $online = rescue(fn () => $this->online->refresh($online), $online, report: false);
        }

        return $online->fresh(['billing']);
    }

    /** Tagihan masih bisa dibayar online dari portal. */
    public function payable(Billing $billing): bool
    {
        return $this->online->customerEnabled() && $this->online->payable($billing);
    }

    public function enabled(): bool
    {
        return $this->online->customerEnabled();
    }

    /** Status untuk tampilan pelanggan (pending yang lewat masa berlaku = kedaluwarsa). */
    public static function displayStatus(OnlinePayment $online): string
    {
        if ($online->status === OnlinePayment::STATUS_PENDING && $online->expires_at?->isPast()) {
            return OnlinePayment::STATUS_EXPIRED;
        }

        return $online->status;
    }
}
