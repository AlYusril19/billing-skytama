<?php

namespace App\Services\Live;

use App\Models\CollectionReceipt;
use App\Models\CollectionSyncItem;
use App\Models\CustomerAccount;
use App\Models\CustomerChangeRequest;
use App\Models\CustomerCompensation;
use App\Models\MitraInvoiceTakedown;
use App\Models\NetworkAction;
use App\Models\NetworkRouter;
use App\Models\OnlinePayment;
use App\Models\ReceiptReprintRequest;
use App\Models\ServiceConnection;
use App\Models\User;

/**
 * Angka "perlu perhatian" untuk badge menu & notifikasi toast (dipantau tiap ±60 detik).
 * Setiap angka hanya dihitung bila user boleh membuka halamannya.
 */
class LiveSummaryService
{
    /**
     * key => [permission (salah satu), label toast, route tujuan, penghitung].
     *
     * @return array<string, array{0: list<string>, 1: string, 2: string, 3: \Closure(): int}>
     */
    private function definitions(): array
    {
        return [
            'network_approval' => [['network.actions.approve'], 'tindakan jaringan menunggu persetujuan', 'network.actions.index',
                fn () => NetworkAction::where('status', NetworkAction::STATUS_PENDING_APPROVAL)->count()],
            'network_failed' => [['network.view'], 'tindakan jaringan gagal (24 jam)', 'network.actions.index',
                fn () => NetworkAction::where('status', NetworkAction::STATUS_FAILED)->where('updated_at', '>=', now()->subDay())->count()],
            'routers_offline' => [['network.view'], 'router tidak dapat dihubungi', 'network.dashboard',
                fn () => NetworkRouter::where('is_active', true)->where('last_status', NetworkRouter::STATUS_OFFLINE)->count()],
            'clients_down' => [['network.view', 'network.monitoring.view'], 'client PPPoE down', 'network.monitoring.index',
                fn () => ServiceConnection::query()->monitoredDown()->count()],
            'receipts_pending' => [['collection.approve-payment'], 'setoran petugas menunggu pengesahan', 'collection.receipts.index',
                fn () => CollectionReceipt::where('status', CollectionReceipt::STATUS_PENDING)->count()],
            'sync_conflicts' => [['collection.approve-payment', 'collection.view'], 'data offline petugas perlu diperiksa', 'collection.sync.index',
                fn () => CollectionSyncItem::openConflicts()->count()],
            'online_pending' => [['payments.online'], 'pembayaran online sedang menunggu', 'online-payments.index',
                fn () => OnlinePayment::where('status', OnlinePayment::STATUS_PENDING)->where('created_at', '>=', now()->subDay())->count()],
            'reprint_requests' => [['receipts.reprint'], 'permintaan cetak ulang kwitansi menunggu', 'receipts.reprint-requests.index',
                fn () => ReceiptReprintRequest::where('status', ReceiptReprintRequest::STATUS_PENDING)->count()],
            'portal_requests' => [['portal.manage'], 'permintaan portal pelanggan menunggu', 'portal-admin.index',
                fn () => CustomerChangeRequest::where('status', CustomerChangeRequest::STATUS_PENDING)->count()
                    + CustomerAccount::where('status', CustomerAccount::STATUS_REQUESTED)->count()],
            'compensations_pending' => [['compensations.approve'], 'kompensasi menunggu persetujuan', 'compensations.index',
                fn () => CustomerCompensation::where('status', CustomerCompensation::STATUS_PENDING)->count()],
            'mitra_takedowns' => [['mitras.invoices.takedown'], 'take down invoice mitra menunggu persetujuan', 'mitras.index',
                fn () => MitraInvoiceTakedown::where('status', MitraInvoiceTakedown::STATUS_PENDING)->count()],
            'payment_cancellations' => [['payments.cancel-approve'], 'pembatalan transaksi menunggu persetujuan', 'payment-cancellations.index',
                fn () => \App\Models\PaymentCancellation::where('status', \App\Models\PaymentCancellation::STATUS_PENDING)->count()],
            'billing_takedowns' => [['billings.takedown'], 'pengajuan take down tagihan menunggu persetujuan', 'billing-takedowns.index',
                fn () => \App\Models\BillingTakedownRequest::where('status', \App\Models\BillingTakedownRequest::STATUS_PENDING)->count()],
            'manual_billings' => [['billings.manual-approve'], 'pengajuan tagihan manual menunggu persetujuan', 'manual-billings.index',
                fn () => \App\Models\ManualBillingRequest::where('status', \App\Models\ManualBillingRequest::STATUS_PENDING)->count()],
        ];
    }

    /**
     * Antrean persetujuan yang dihitung langsung dari tabel sumber (Notification Center).
     * Terpisah dari status baca notifikasi: approval tetap terhitung walau notifikasinya
     * sudah dibaca / diarsipkan, dan hilang hanya setelah diputuskan di modul asal.
     */
    public const APPROVAL_KEYS = ['receipts_pending', 'sync_conflicts', 'reprint_requests', 'network_approval', 'compensations_pending', 'portal_requests', 'mitra_takedowns', 'payment_cancellations', 'billing_takedowns', 'manual_billings'];

    /**
     * @return array<string, array{count: int, label: string, url: string}>
     */
    public function approvals(User $user): array
    {
        // Hanya yang bisa DITINDAK: konflik sinkron boleh dilihat collection.view, tapi diperiksa approver.
        return array_filter(
            $this->for($user, self::APPROVAL_KEYS),
            fn (string $key) => $key !== 'sync_conflicts' || $user->can('collection.approve-payment'),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * @param  list<string>|null  $only
     * @return array<string, array{count: int, label: string, url: string}>
     */
    public function for(User $user, ?array $only = null): array
    {
        $result = [];

        foreach ($this->definitions() as $key => [$permissions, $label, $route, $count]) {
            if ($only !== null && ! in_array($key, $only, true)) {
                continue;
            }

            if (! $user->canAny($permissions)) {
                continue;
            }

            $result[$key] = ['count' => (int) $count(), 'label' => $label, 'url' => route($route)];
        }

        return $result;
    }
}
