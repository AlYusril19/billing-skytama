<?php

namespace App\Services\Network;

use App\Models\CustomerService;
use App\Models\NetworkAction;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\BillingStatsService;
use App\Services\Configuration\ConfigurationService;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Review Restore (Phase 11). Pembayaran tidak pernah memulihkan layanan
 * otomatis: admin memilih layanan suspend lalu menyetujui restore.
 *
 * - Layak (tanpa tunggakan lewat batas suspend) → boleh dipilih.
 * - Masih menunggak → hanya dengan alasan (override), tercatat di tindakan & audit.
 * - Terpetakan → tindakan jaringan restore (status aktif setelah terverifikasi).
 * - Belum terpetakan → status Billing saja, khusus user dengan network.actions.approve.
 */
class RestoreReviewService
{
    public function __construct(
        private BillingStatsService $stats,
        private ConfigurationService $configuration,
        private NetworkActionService $actions,
        private AuditLogger $audit,
    ) {}

    public function suspendAfterDays(): int
    {
        return (int) $this->configuration->get('suspend_after_days', 15);
    }

    /** @return Collection<int, CustomerService> */
    public function candidates(): Collection
    {
        $candidates = $this->stats->restoreCandidates($this->suspendAfterDays());

        $open = NetworkAction::query()
            ->whereIn('customer_service_id', $candidates->pluck('id'))
            ->whereIn('status', NetworkAction::OPEN_STATUSES)
            ->get()
            ->keyBy('customer_service_id');

        return $candidates->each(function (CustomerService $service) use ($open) {
            $service->open_network_action = $open[$service->id] ?? null;
        });
    }

    /**
     * @param  list<int>  $serviceIds
     * @return array{network: int, direct: int, skipped: list<string>}
     */
    public function process(array $serviceIds, ?string $reason = null, ?User $user = null): array
    {
        $user ??= Auth::user();
        $canApprove = (bool) $user?->can('network.actions.approve');
        $requireMapping = (bool) config('services.routeros.require_mapping', false);
        $reason = filled($reason) ? trim($reason) : null;

        $candidates = $this->stats->restoreCandidates($this->suspendAfterDays())
            ->whereIn('id', array_map('intval', $serviceIds));

        $result = ['network' => 0, 'direct' => 0, 'skipped' => []];

        foreach ($candidates as $service) {
            if (! $service->restore_eligible && $reason === null) {
                $result['skipped'][] = "{$service->service_number}: masih menunggak; isi alasan untuk restore.";

                continue;
            }

            $snapshot = [
                'outstanding' => $service->restore_outstanding,
                'overdue_count' => $service->restore_overdue_count,
                'override' => ! $service->restore_eligible,
            ];

            if ($service->isNetworkMapped()) {
                try {
                    $this->actions->request($service, NetworkAction::TYPE_RESTORE, [
                        'source' => 'restore_review',
                        'reason' => $reason ?? 'Review Restore: tunggakan sudah lunas',
                        'billing_snapshot' => $snapshot,
                        'auto_approve' => $canApprove,
                        'user' => $user,
                    ]);
                    $result['network']++;
                } catch (DomainException $e) {
                    $result['skipped'][] = $e->getMessage();
                }

                continue;
            }

            if ($requireMapping) {
                $result['skipped'][] = "{$service->service_number}: belum dipetakan ke PPPoE secret.";

                continue;
            }

            if (! $canApprove) {
                $result['skipped'][] = "{$service->service_number}: restore tanpa router butuh persetujuan admin.";

                continue;
            }

            $service->update(['status' => CustomerService::STATUS_ACTIVE]);
            $this->audit->record('network.restore_direct', 'network', $service, ['status' => 'suspended'], [
                'status' => 'active',
                'reason' => $reason,
            ] + $snapshot, "{$service->service_number} (belum dipetakan PPPoE)");
            $result['direct']++;
        }

        return $result;
    }
}
