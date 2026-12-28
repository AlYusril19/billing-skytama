<?php

namespace App\Services\Billing;

use App\Events\NotificationCenter\ApprovalDecided;
use App\Events\NotificationCenter\ApprovalRequested;
use App\Models\Billing;
use App\Models\BillingTakedownRequest;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Pengajuan take down / koreksi tagihan oleh operator, disetujui admin (permintaan owner 2026-12-28).
 * Pengajuan tidak mengubah apa pun; saat disetujui dijalankan lewat BillingCorrectionService dengan aturan
 * yang sama dan dihitung ulang dari data terbaru. Pemegang billings.takedown tidak perlu mengajukan.
 */
class BillingTakedownRequestService
{
    public const REQUEST_PERMISSION = 'billings.takedown-request';

    public function __construct(private BillingCorrectionService $corrections, private AuditLogger $audit) {}

    public static function canApprove(?User $user): bool
    {
        return (bool) $user?->can(BillingCorrectionService::PERMISSION);
    }

    public function pendingFor(Billing $billing): ?BillingTakedownRequest
    {
        return BillingTakedownRequest::query()->with('requester:id,name')
            ->where('billing_id', $billing->id)->where('status', BillingTakedownRequest::STATUS_PENDING)->first();
    }

    /**
     * @param  array<string, mixed>  $data  isian tervalidasi BillingCorrectionService::rules()
     *
     * @throws DomainException
     */
    public function request(Billing $billing, array $data, User $user): BillingTakedownRequest
    {
        if (! $user->can(self::REQUEST_PERMISSION)) {
            throw new DomainException('Anda tidak berhak mengajukan take down tagihan.');
        }

        return DB::transaction(function () use ($billing, $data, $user) {
            // Kunci tagihannya: dua pengajuan bersamaan tidak bisa sama-sama masuk.
            $locked = Billing::query()->whereKey($billing->id)->lockForUpdate()->firstOrFail();
            if ($this->pendingFor($locked)) {
                throw new DomainException('Sudah ada pengajuan take down untuk tagihan ini yang menunggu persetujuan admin.');
            }
            $preview = $this->preview($locked, $data);

            $request = BillingTakedownRequest::create([
                'billing_id' => $locked->id,
                'customer_id' => $locked->customer_id,
                'invoice_number' => $locked->invoice_number,
                'action' => $data['action'],
                'payload' => $data,
                'total_before' => $preview['total_before'],
                'total_after' => $preview['total_after'],
                'reason' => $data['reason'],
                'status' => BillingTakedownRequest::STATUS_PENDING,
                'requested_by' => $user->id,
            ]);
            $this->audit->record('billing.takedown_requested', 'billing', $request, null,
                ['action' => $request->action, 'reason' => $request->reason, 'total_before' => $preview['total_before'], 'total_after' => $preview['total_after']],
                $request->invoice_number, ['billing_id' => $locked->id, 'customer_id' => $locked->customer_id]);
            ApprovalRequested::dispatch('billing_takedown', $request->id, $user->id);

            return $request;
        });
    }

    /**
     * Dampak pengajuan menurut data saat ini.
     *
     * @return array{items: list<array<string, mixed>>, total_before: float, total_after: float}
     *
     * @throws DomainException tagihannya sudah tidak bisa di-take down
     */
    public function preview(Billing $billing, array $data): array
    {
        if ($billing->status === Billing::STATUS_CANCELLED) {
            throw new DomainException("Tagihan {$billing->invoice_number} sudah dibatalkan.");
        }
        if ($block = $this->corrections->blockReason($billing)) {
            throw new DomainException($block);
        }

        return $this->corrections->preview($billing, $data);
    }

    /**
     * $expectedAfter = total sesudah yang dilihat admin di layar; bila hitungannya sudah berubah, minta dilihat ulang.
     *
     * @throws DomainException
     */
    public function approve(BillingTakedownRequest $request, User $user, float $expectedAfter, ?string $note = null): BillingTakedownRequest
    {
        return DB::transaction(function () use ($request, $user, $expectedAfter, $note) {
            $locked = $this->lockPending($request, $user);
            $billing = $locked->billing ?? throw new DomainException('Tagihannya sudah tidak ada; tolak pengajuan ini.');

            if (abs($this->preview($billing, $locked->payload)['total_after'] - $expectedAfter) >= 0.01) {
                throw new DomainException('Hitungan tagihan berubah sejak halaman ini dibuka. Periksa lagi dampaknya, lalu setujui.');
            }

            $requester = $locked->requester?->name;
            $this->corrections->execute($billing, ['reason' => $locked->reason.($requester ? " (diajukan {$requester})" : '')] + $locked->payload, $user);

            return $this->decide($locked, BillingTakedownRequest::STATUS_APPROVED, $user, $note);
        });
    }

    /** @throws DomainException */
    public function reject(BillingTakedownRequest $request, User $user, string $note): BillingTakedownRequest
    {
        return DB::transaction(fn () => $this->decide($this->lockPending($request, $user), BillingTakedownRequest::STATUS_REJECTED, $user, $note));
    }

    private function lockPending(BillingTakedownRequest $request, User $user): BillingTakedownRequest
    {
        if (! self::canApprove($user)) {
            throw new DomainException('Take down tagihan harus disetujui admin.');
        }
        $locked = BillingTakedownRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
        if ($locked->status !== BillingTakedownRequest::STATUS_PENDING) {
            throw new DomainException('Pengajuan ini sudah diputuskan.');
        }

        return $locked;
    }

    private function decide(BillingTakedownRequest $request, string $status, User $user, ?string $note): BillingTakedownRequest
    {
        $request->update(['status' => $status, 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note]);
        $this->audit->record('billing.takedown_'.$status, 'billing', $request, ['status' => BillingTakedownRequest::STATUS_PENDING],
            ['status' => $status, 'action' => $request->action, 'reason' => $request->reason, 'note' => $note],
            $request->invoice_number, ['billing_id' => $request->billing_id, 'customer_id' => $request->customer_id]);
        ApprovalDecided::dispatch('billing_takedown', $request->id, $status, $user->id, $note);

        return $request;
    }
}
