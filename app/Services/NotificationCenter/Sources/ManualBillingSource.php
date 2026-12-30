<?php

namespace App\Services\NotificationCenter\Sources;

use App\Models\ManualBillingRequest;
use App\Services\Billing\ManualBillingService;
use Illuminate\Database\Eloquent\Model;

/** Pengajuan tagihan manual masa migrasi — disetujui superadmin / owner. */
class ManualBillingSource extends ApprovalSource
{
    public function key(): string
    {
        return 'manual_billing';
    }

    public function model(): string
    {
        return ManualBillingRequest::class;
    }

    public function module(): string
    {
        return 'billing';
    }

    public function permission(): string
    {
        return ManualBillingService::APPROVE_PERMISSION;
    }

    /** @param  ManualBillingRequest  $subject */
    public function title(Model $subject): string
    {
        return 'Tagihan manual '.($subject->loadMissing('customer:id,name')->customer?->name ?? '-');
    }

    /** @param  ManualBillingRequest  $subject */
    public function body(Model $subject): ?string
    {
        return implode(' · ', [
            count($subject->items).' bulan',
            self::money($subject->total_before).' → '.self::money($subject->total_after),
            $subject->reason,
        ]);
    }

    /** @param  ManualBillingRequest  $subject */
    public function reference(Model $subject): ?string
    {
        return $subject->loadMissing('customer:id,name,customer_code')->customer?->customer_code;
    }

    public function reviewUrl(Model $subject): string
    {
        return route('manual-billings.index');
    }

    /** @param  ManualBillingRequest  $subject */
    public function requesterUrl(Model $subject): ?string
    {
        return route('manual-billings.index', ['status' => 'all']);
    }

    /** @param  ManualBillingRequest  $subject */
    public function status(Model $subject): string
    {
        return $subject->status;
    }

    /** @param  ManualBillingRequest  $subject */
    public function requesterId(Model $subject): ?int
    {
        return $subject->requested_by;
    }

    /** @param  ManualBillingRequest  $subject */
    public function requesterName(Model $subject): ?string
    {
        return $subject->loadMissing('requester:id,name')->requester?->name;
    }

    /** @param  ManualBillingRequest  $subject */
    public function decisionTitle(Model $subject, string $status): string
    {
        return $this->title($subject).($status === 'approved' ? ' disetujui' : ' ditolak');
    }
}
