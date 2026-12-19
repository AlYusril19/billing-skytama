<?php

namespace App\Services\PaymentGateway;

/**
 * Kontrak payment gateway (Phase 12).
 *
 * OnlinePaymentService (billing, deposit, idempotensi, pencatatan Payment) hanya
 * bergantung pada kontrak ini. Mengganti provider = membuat implementasi baru dan
 * mengubah binding di AppServiceProvider; proses Billing & Payment tidak berubah.
 * Implementasi saat ini: DuitkuClient (Duitku POP).
 */
interface PaymentGatewayClient
{
    /** Kode provider yang disimpan di online_payments.gateway (mis. "duitku"). */
    public function name(): string;

    /** Gateway aktif dan kredensial lengkap. */
    public function enabled(): bool;

    /** Memakai lingkungan uji coba gateway (tidak ada uang sungguhan). */
    public function sandbox(): bool;

    /**
     * Buat transaksi/invoice di gateway.
     *
     * @param  array{amount: int, merchant_order_id: string, product_details: string, email: string, customer_name: string, phone: ?string, callback_url: string, return_url: string, expiry_minutes: int}  $data
     * @return array{reference: string, payment_url: string}
     *
     * @throws GatewayException
     */
    public function createInvoice(array $data): array;

    /**
     * Cek status transaksi lewat API server-to-server resmi provider.
     * status: paid | pending | failed.
     *
     * @return array{status: string, reference: ?string, amount: ?string, fee: ?string, message: ?string}
     *
     * @throws GatewayException
     */
    public function checkStatus(string $merchantOrderId): array;

    /** Verifikasi signature callback/webhook sesuai dokumentasi provider. */
    public function validCallbackSignature(array $payload): bool;

    /** IP pengirim callback termasuk daftar resmi provider (bila verifikasi IP aktif). */
    public function allowedCallbackIp(?string $ip): bool;

    /**
     * Normalisasi payload callback yang SUDAH terverifikasi.
     *
     * @return array{order_id: string, amount: float, paid: bool, reference: ?string, payment_code: ?string, payload: array}
     */
    public function parseCallback(array $payload): array;

    /** URL library JS untuk membuka halaman bayar di dalam web (popup); null = hanya redirect. */
    public function checkoutScriptUrl(): ?string;
}
