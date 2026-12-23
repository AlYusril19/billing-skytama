<?php

namespace App\Services\Notification;

use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\NetworkAction;
use App\Models\NetworkRouter;
use App\Models\NotificationLog;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Services\Audit\AuditLogger;
use App\Services\PaymentGateway\OnlinePaymentService;
use Carbon\Carbon;

/**
 * Menyusun & mengantrikan notifikasi terkait tagihan.
 *
 * - WhatsApp → pelanggan (tagihan baru, pengingat, bukti bayar).
 * - Telegram → admin (pembayaran masuk, ringkasan generate).
 *
 * Semua method aman dipanggil kapan saja: bila channel nonaktif atau nomor
 * tidak valid, tidak ada pesan yang dibuat. Kegagalan di sini tidak boleh
 * menggagalkan proses billing/pembayaran, jadi pemanggil membungkusnya
 * dengan rescue().
 */
class BillingNotifier
{
    public function __construct(
        private NotificationService $notifications,
        private NotificationSettings $settings,
    ) {}

    /** @param  iterable<int>  $billingIds */
    public function invoicesIssued(iterable $billingIds): int
    {
        if (! $this->settings->notifyInvoiceIssued()) {
            return 0;
        }

        $count = 0;

        Billing::query()
            ->whereIn('id', collect($billingIds)->all())
            ->with(['customer', 'billingPeriod'])
            ->orderBy('id')
            ->each(function (Billing $billing) use (&$count) {
                $count += $this->queueForBilling($billing, 'invoice_issued', "invoice_issued:billing:{$billing->id}") ? 1 : 0;
            });

        return $count;
    }

    /**
     * Kirim ulang info tagihan setelah koreksi salah input (dipilih admin). Kunci dedupe per koreksi, karena
     * pesan tagihan pertama untuk invoice yang sama sudah pernah dikirim.
     *
     * @param  iterable<Billing>  $billings
     */
    public function invoicesCorrected(iterable $billings): int
    {
        $count = 0;

        foreach ($billings as $billing) {
            $billing->loadMissing(['customer', 'billingPeriod']);
            $count += $this->queueForBilling($billing, 'invoice_issued', "invoice_issued:billing:{$billing->id}:koreksi:".now()->format('YmdHis')) ? 1 : 0;
        }

        return $count;
    }

    /**
     * Pengingat otomatis harian (dipanggil `notifications:send-reminders`).
     *
     * @return array{due: int, overdue: int}
     */
    public function scheduledReminders(?Carbon $today = null): array
    {
        $today = ($today ?? today())->copy()->startOfDay();
        $result = ['due' => 0, 'overdue' => 0];

        if (! $this->settings->whatsappEnabled()) {
            return $result;
        }

        foreach ($this->settings->dueReminderDays() as $days) {
            foreach ($this->unpaidDueOn($today->copy()->addDays($days)) as $billing) {
                $key = "due_reminder:billing:{$billing->id}:{$billing->due_date->toDateString()}:{$days}";
                $result['due'] += $this->queueForBilling($billing, 'due_reminder', $key) ? 1 : 0;
            }
        }

        foreach ($this->settings->overdueReminderDays() as $days) {
            if ($days < 1) {
                continue; // jatuh tempo hari ini belum overdue
            }

            foreach ($this->unpaidDueOn($today->copy()->subDays($days)) as $billing) {
                $key = "overdue_reminder:billing:{$billing->id}:{$billing->due_date->toDateString()}:{$days}";
                $result['overdue'] += $this->queueForBilling($billing, 'overdue_reminder', $key, $days) ? 1 : 0;
            }
        }

        return $result;
    }

    /**
     * Pengingat manual dari halaman billing. Tidak memakai dedupe agar bisa
     * dikirim ulang kapan saja; template mengikuti status jatuh tempo.
     *
     * @throws \DomainException bila WhatsApp nonaktif / billing tidak dapat diingatkan
     */
    public function manualReminder(Billing $billing, ?int $userId = null): NotificationLog
    {
        if (! $this->settings->whatsappEnabled()) {
            throw new \DomainException('Notifikasi WhatsApp belum diaktifkan di Konfigurasi.');
        }

        if ($billing->status !== Billing::STATUS_UNPAID) {
            throw new \DomainException('Hanya tagihan yang belum lunas yang dapat diingatkan.');
        }

        $billing->loadMissing(['customer', 'billingPeriod']);
        $phone = NotificationService::normalizePhone($billing->customer?->phone);

        if ($phone === null) {
            throw new \DomainException('Nomor WhatsApp pelanggan kosong atau tidak valid.');
        }

        $template = $billing->isOverdue() ? 'overdue_reminder' : 'due_reminder';

        app(AuditLogger::class)->record('notification.reminder', 'notifications', $billing, null, null, $billing->invoice_number, ['recipient' => $phone, 'template' => $template]);

        return $this->notifications->queue(
            NotificationLog::CHANNEL_WHATSAPP,
            'manual_reminder',
            $phone,
            $this->render($this->settings->template($template), $this->billingVars($billing)),
            $this->context($billing) + ['created_by' => $userId],
        );
    }

    public function paymentReceived(Payment $payment): void
    {
        $payment->loadMissing(['billing.customer', 'billing.billingPeriod']);
        $billing = $payment->billing;

        if (! $billing) {
            return;
        }

        $vars = array_merge($this->billingVars($billing), [
            '{dibayar}' => $this->money($payment->amount),
            '{tanggal_bayar}' => $payment->payment_date?->translatedFormat('d F Y') ?? '',
        ]);

        if ($this->settings->notifyPaymentReceived()) {
            $phone = NotificationService::normalizePhone($billing->customer?->phone);

            if ($phone !== null) {
                $this->notifications->queue(
                    NotificationLog::CHANNEL_WHATSAPP,
                    'payment_received',
                    $phone,
                    $this->render($this->settings->template('payment_received'), $vars),
                    $this->context($billing) + ['payment_id' => $payment->id, 'created_by' => $payment->created_by],
                    "payment_received:payment:{$payment->id}"
                );
            }
        }

        $this->toAdmins(
            'admin_payment',
            "💰 Pembayaran masuk\n"
            ."{$billing->customer_name} · {$billing->invoice_number}\n"
            ."Nominal: {$vars['{dibayar}']} ({$payment->methodLabel()})\n"
            .'Status: '.($billing->status === Billing::STATUS_PAID ? 'LUNAS' : 'sisa '.$vars['{sisa}']),
            "admin_payment:payment:{$payment->id}",
            $this->context($billing) + ['payment_id' => $payment->id]
        );
    }

    public function generateSummary(BillingPeriod $period, int $created, ?string $source = null): void
    {
        if ($created < 1) {
            return;
        }

        $month = Carbon::create($period->year, $period->month, 1)->translatedFormat('F Y');

        $this->toAdmins(
            'admin_generate',
            "🧾 Generate billing {$month}\n"
            ."{$created} tagihan baru dibuat".($source ? " ({$source})" : '').'.',
            null,
            []
        );
    }

    /** Peringatan admin: pembayaran online masuk tetapi perlu ditangani manual. */
    public function onlinePaymentNeedsReview(OnlinePayment $online): void
    {
        $billing = $online->billing;

        $this->toAdmins(
            'admin_payment',
            '⚠️ Pembayaran online perlu dicek
'
            .($billing ? "{$billing->customer_name} · {$billing->invoice_number}
" : ($online->customer ? "{$online->customer->name} · isi saldo
" : ''))
            .'Nominal: '.$this->money($online->amount).' ('.$online->paymentCodeLabel().')
'
            .$online->review_note,
            "online_review:{$online->id}",
            $billing ? $this->context($billing) : []
        );
    }

    /** Peringatan admin: router MikroTik tidak dapat dihubungi (Phase 11). */
    public function routerOffline(NetworkRouter $router): void
    {
        $this->networkTelegram(
            "🔴 Router {$router->name} tidak dapat dihubungi\n"
            .'Terakhir terlihat: '.($router->last_seen_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? '-')."\n"
            .(string) $router->last_error,
            "router_offline:{$router->id}:".now()->format('YmdHi')
        );
    }

    /**
     * Telegram ke grup jaringan/NOC (telegram_network_chat_ids, kosong = chat admin):
     * router down/pulih & dugaan gangguan massal.
     */
    public function networkTelegram(string $message, string $dedupeKey): void
    {
        foreach ($this->settings->telegramNetworkChatIds() as $chatId) {
            $this->notifications->queue(
                NotificationLog::CHANNEL_TELEGRAM,
                'admin_network',
                $chatId,
                $message,
                ['recipient_name' => 'Jaringan'],
                "{$dedupeKey}:{$chatId}"
            );
        }
    }

    /** Peringatan admin: tindakan suspend / restore gagal (Phase 11). */
    public function networkActionFailed(NetworkAction $action): void
    {
        $service = $action->service;

        $this->toAdmins(
            'admin_network',
            '⚠️ '.$action->typeLabel().' gagal'."\n"
            .($service ? ($service->customer?->name ?? '-')." · {$service->service_number}\n" : '')
            .'PPPoE: '.($action->pppoe_username ?? '-')."\n"
            .(string) $action->error,
            "network_action_failed:{$action->id}",
            []
        );
    }

    /** Render template: ganti {placeholder} dengan nilai. */
    public function render(string $template, array $vars): string
    {
        return strtr($template, $vars);
    }

    /** Nilai placeholder untuk satu billing. */
    public function billingVars(Billing $billing, ?int $daysOverdue = null): array
    {
        $period = $billing->billingPeriod;

        return [
            '{nama}' => $billing->customer?->name ?? $billing->customer_name,
            // Nama yang dikenal di lapangan; sama dengan {nama} bila tidak ada alias.
            '{alias}' => $billing->customer?->fieldName() ?? $billing->customer_name,
            '{invoice}' => $billing->invoice_number,
            '{periode}' => $period ? Carbon::create($period->year, $period->month, 1)->translatedFormat('F Y') : '',
            '{layanan}' => (string) $billing->service_number,
            '{paket}' => (string) $billing->package_name,
            '{tagihan}' => $this->money($billing->total_amount),
            '{sisa}' => $this->money($billing->outstandingAmount()),
            '{jatuh_tempo}' => $billing->due_date?->translatedFormat('d F Y') ?? '',
            '{hari_lewat}' => (string) ($daysOverdue ?? $billing->daysPastDue()),
            '{dibayar}' => '',
            '{tanggal_bayar}' => '',
            '{perusahaan}' => $this->settings->company('company_short_name') ?: $this->settings->company('company_name'),
            '{telepon_perusahaan}' => $this->settings->company('company_phone'),
            // Link bayar online (Duitku); kosong bila gateway nonaktif / tagihan sudah lunas.
            '{link_portal}' => (string) rescue(fn () => route('portal.login'), '', report: false),
            '{link_bayar}' => (string) rescue(fn () => app(OnlinePaymentService::class)->publicUrlIfPayable($billing), '', report: false),
        ];
    }

    private function queueForBilling(Billing $billing, string $type, string $dedupeKey, ?int $daysOverdue = null): bool
    {
        $phone = NotificationService::normalizePhone($billing->customer?->phone);

        if ($phone === null) {
            return false;
        }

        return $this->notifications->queue(
            NotificationLog::CHANNEL_WHATSAPP,
            $type,
            $phone,
            $this->render($this->settings->template($type), $this->billingVars($billing, $daysOverdue)),
            $this->context($billing),
            $dedupeKey
        ) !== null;
    }

    private function toAdmins(string $type, string $message, ?string $dedupeKey, array $context): void
    {
        if (! $this->settings->telegramEnabled()) {
            return;
        }

        foreach ($this->settings->telegramAdminChatIds() as $chatId) {
            $this->notifications->queue(
                NotificationLog::CHANNEL_TELEGRAM,
                $type,
                $chatId,
                $message,
                $context + ['recipient_name' => 'Admin'],
                $dedupeKey ? "{$dedupeKey}:{$chatId}" : null
            );
        }
    }

    /** Tagihan belum lunas dengan jatuh tempo tanggal tertentu (pelanggan tidak diarsipkan). */
    private function unpaidDueOn(Carbon $date)
    {
        return Billing::query()
            ->where('status', Billing::STATUS_UNPAID)
            ->whereDate('due_date', $date->toDateString())
            ->whereHas('customer', fn ($q) => $q->withoutTrashed())
            ->with(['customer', 'billingPeriod'])
            ->withSum('payments', 'amount')
            ->orderBy('id')
            ->get()
            ->filter(fn (Billing $billing) => $billing->outstandingAmount() > 0);
    }

    private function context(Billing $billing): array
    {
        return [
            'customer_id' => $billing->customer_id,
            'billing_id' => $billing->id,
            'recipient_name' => $billing->customer?->name ?? $billing->customer_name,
        ];
    }

    private function money(mixed $amount): string
    {
        return 'Rp '.number_format((float) $amount, 0, ',', '.');
    }
}
