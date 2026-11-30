<?php

namespace App\Services\Live;

use App\Models\CollectionReceipt;
use App\Models\CollectionSyncItem;
use App\Models\CustomerAccount;
use App\Models\CustomerChangeRequest;
use App\Models\NetworkAction;
use App\Models\NetworkRouter;
use App\Models\OnlinePayment;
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
            'receipts_pending' => [['collection.approve-payment'], 'setoran petugas menunggu pengesahan', 'collection.receipts.index',
                fn () => CollectionReceipt::where('status', CollectionReceipt::STATUS_PENDING)->count()],
            'sync_conflicts' => [['collection.approve-payment', 'collection.view'], 'data offline petugas perlu diperiksa', 'collection.sync.index',
                fn () => CollectionSyncItem::openConflicts()->count()],
            'online_pending' => [['payments.online'], 'pembayaran online sedang menunggu', 'online-payments.index',
                fn () => OnlinePayment::where('status', OnlinePayment::STATUS_PENDING)->where('created_at', '>=', now()->subDay())->count()],
            'portal_requests' => [['portal.manage'], 'permintaan portal pelanggan menunggu', 'portal-admin.index',
                fn () => CustomerChangeRequest::where('status', CustomerChangeRequest::STATUS_PENDING)->count()
                    + CustomerAccount::where('status', CustomerAccount::STATUS_REQUESTED)->count()],
        ];
    }

    /**
     * @return array<string, array{count: int, label: string, url: string}>
     */
    public function for(User $user): array
    {
        $result = [];

        foreach ($this->definitions() as $key => [$permissions, $label, $route, $count]) {
            if (! $user->canAny($permissions)) {
                continue;
            }

            $result[$key] = ['count' => (int) $count(), 'label' => $label, 'url' => route($route)];
        }

        return $result;
    }
}
