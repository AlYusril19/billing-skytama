<?php

namespace App\Services\Notification;

use App\Models\CustomerAccount;
use App\Models\CustomerChangeRequest;
use App\Models\CustomerService;
use App\Models\NotificationLog;
use App\Models\OnlinePayment;

/**
 * Notifikasi Phase 12 lewat infrastruktur yang sudah ada (antrian notification_logs,
 * WhatsApp ke pelanggan, Telegram ke admin). Tidak ada provider baru.
 *
 * Notifikasi tidak pernah menjadi sumber status: semua isi pesan dibaca dari data
 * yang sudah diverifikasi backend.
 */
class PortalNotifier
{
    public function __construct(
        private NotificationService $notifications,
        private NotificationSettings $settings,
    ) {}

    /**
     * Link aktivasi akun (undangan admin / aktivasi mandiri disetujui).
     * Dikirim walau notifikasi otomatis lain dimatikan, asalkan WhatsApp aktif.
     */
    public function invitation(CustomerAccount $account, string $url): ?NotificationLog
    {
        return $this->toCustomer($account, 'portal_invite',
            "Halo {$this->name($account)},\n\n"
            ."Akun portal pelanggan {$this->company()} Anda sudah disiapkan.\n"
            ."No. Pelanggan: {$account->customer?->customer_code}\n\n"
            ."Buat password Anda lewat link berikut (berlaku 24 jam, sekali pakai):\n{$url}\n\n"
            .'Jangan bagikan link ini kepada siapa pun.'
        );
    }

    public function passwordReset(CustomerAccount $account, string $url): ?NotificationLog
    {
        return $this->toCustomer($account, 'portal_reset',
            "Halo {$this->name($account)},\n\n"
            ."Kami menerima permintaan reset password portal {$this->company()}.\n"
            ."Buat password baru lewat link berikut (berlaku 60 menit, sekali pakai):\n{$url}\n\n"
            .'Abaikan pesan ini bila Anda tidak memintanya. Jangan bagikan link ini.'
        );
    }

    public function activationRequested(CustomerAccount $account): void
    {
        $this->toAdmins('admin_portal',
            "🔑 Permintaan aktivasi portal\n{$account->displayName()}\nSetujui di menu Portal Pelanggan.",
            "portal_request:{$account->id}:".$account->requested_at?->timestamp
        );
    }

    public function changeRequested(CustomerChangeRequest $request): void
    {
        $fields = implode(', ', array_map(fn ($f) => CustomerChangeRequest::FIELDS[$f] ?? $f, array_keys($request->new_values)));

        $this->toAdmins('admin_portal',
            "✏️ Permintaan ubah data pelanggan\n"
            .($request->customer?->customer_code ?? '')." · {$request->customer?->name}\nData: {$fields}",
            "portal_change:{$request->id}"
        );
    }

    public function changeReviewed(CustomerChangeRequest $request): ?NotificationLog
    {
        $account = $request->account;

        if (! $account) {
            return null;
        }

        $approved = $request->status === CustomerChangeRequest::STATUS_APPROVED;

        return $this->toCustomer($account, 'portal_change_reviewed',
            "Halo {$this->name($account)},\n\nPermintaan perubahan data Anda "
            .($approved ? 'sudah DISETUJUI dan diperbarui.' : 'DITOLAK.')
            .($request->review_note ? "\nCatatan: {$request->review_note}" : '')
            ."\n\n{$this->company()}",
            "portal_change_reviewed:{$request->id}"
        );
    }

    /** Instruksi pembayaran setelah pelanggan membuat transaksi dari portal. */
    public function paymentInstructions(OnlinePayment $online): ?NotificationLog
    {
        if (! $this->settings->notifyPortalTransactions() || $online->source !== OnlinePayment::SOURCE_PORTAL) {
            return null;
        }

        $online->loadMissing(['customer', 'billing']);

        return $this->queueWhatsapp($online->customer?->phone, 'portal_payment_instructions',
            "Halo {$online->customer?->name},\n\n"
            .($online->billing ? "Transaksi pembayaran tagihan {$online->billing->invoice_number} sudah dibuat." : 'Transaksi isi saldo sudah dibuat.')."\n"
            ."No. Transaksi: {$online->merchant_order_id}\n"
            .'Nominal: '.$this->money($online->amount)."\n"
            .($online->expires_at ? 'Bayar sebelum: '.$online->expires_at->timezone('Asia/Jakarta')->translatedFormat('d F Y H:i')." WIB\n" : '')
            ."\nPilih metode & lihat instruksi bayar (VA, QRIS, gerai retail) di:\n"
            .route('portal.transactions.show', $online->merchant_order_id)
            ."\n\nStatus pembayaran diperbarui otomatis setelah pembayaran diterima.",
            ['customer_id' => $online->customer_id, 'billing_id' => $online->billing_id],
            "portal_instructions:{$online->id}"
        );
    }

    /** Pembayaran gagal / kedaluwarsa (hanya transaksi yang dibuat pelanggan sendiri). */
    public function paymentUnsuccessful(OnlinePayment $online): ?NotificationLog
    {
        if (! $this->settings->notifyPortalTransactions()
            || ! in_array($online->source, [OnlinePayment::SOURCE_PORTAL, OnlinePayment::SOURCE_PUBLIC], true)) {
            return null;
        }

        $online->loadMissing(['customer', 'billing']);
        $label = $online->status === OnlinePayment::STATUS_EXPIRED ? 'kedaluwarsa' : 'tidak berhasil';

        return $this->queueWhatsapp($online->customer?->phone, 'portal_payment_failed',
            "Halo {$online->customer?->name},\n\n"
            ."Transaksi {$online->merchant_order_id} sebesar ".$this->money($online->amount)." {$label}. Tidak ada dana yang dicatat.\n"
            .($online->billing ? "Tagihan {$online->billing->invoice_number} masih bisa dibayar lewat portal: ".route('portal.billings.show', $online->billing->invoice_number) : ''),
            ['customer_id' => $online->customer_id, 'billing_id' => $online->billing_id],
            "portal_failed:{$online->id}"
        );
    }

    /** Perubahan status layanan yang relevan bagi pelanggan. */
    public function serviceStatusChanged(CustomerService $service, ?string $from, ?string $to): ?NotificationLog
    {
        if (! $this->settings->notifyServiceStatus() || $from === $to) {
            return null;
        }

        $text = match (true) {
            $to === CustomerService::STATUS_SUSPENDED => 'sementara DIHENTIKAN (suspend). Silakan lunasi tagihan atau hubungi kami agar layanan aktif kembali.',
            $to === CustomerService::STATUS_ACTIVE && in_array($from, [CustomerService::STATUS_SUSPENDED, CustomerService::STATUS_TERMINATED], true) => 'sudah AKTIF kembali. Terima kasih.',
            $to === CustomerService::STATUS_TERMINATED => 'telah DIPUTUS. Rincian tagihan akhir / refund dapat dilihat di portal pelanggan.',
            default => null,
        };

        if ($text === null) {
            return null;
        }

        $service->loadMissing('customer');

        return $this->queueWhatsapp($service->customer?->phone, 'service_status',
            "Halo {$service->customer?->name},\n\nLayanan internet {$service->service_number} {$text}\n\n{$this->company()}",
            ['customer_id' => $service->customer_id],
            "service_status:{$service->id}:{$to}:".now()->format('YmdHi')
        );
    }

    private function toCustomer(CustomerAccount $account, string $type, string $message, ?string $dedupe = null): ?NotificationLog
    {
        $account->loadMissing('customer');

        return $this->queueWhatsapp($account->customer?->phone, $type, $message, ['customer_id' => $account->customer_id], $dedupe);
    }

    private function queueWhatsapp(?string $phone, string $type, string $message, array $context, ?string $dedupe): ?NotificationLog
    {
        $phone = NotificationService::normalizePhone($phone);

        if (! $this->settings->whatsappEnabled() || $phone === null) {
            return null;
        }

        return $this->notifications->queue(NotificationLog::CHANNEL_WHATSAPP, $type, $phone, $message, $context, $dedupe);
    }

    private function toAdmins(string $type, string $message, ?string $dedupe): void
    {
        if (! $this->settings->telegramEnabled()) {
            return;
        }

        foreach ($this->settings->telegramAdminChatIds() as $chatId) {
            $this->notifications->queue(NotificationLog::CHANNEL_TELEGRAM, $type, $chatId, $message,
                ['recipient_name' => 'Admin'], $dedupe ? "{$dedupe}:{$chatId}" : null);
        }
    }

    private function name(CustomerAccount $account): string
    {
        return (string) ($account->customer?->name ?? 'Pelanggan');
    }

    private function company(): string
    {
        return $this->settings->company('company_short_name') ?: $this->settings->company('company_name', config('app.name'));
    }

    private function money(mixed $amount): string
    {
        return 'Rp '.number_format((float) $amount, 0, ',', '.');
    }
}
