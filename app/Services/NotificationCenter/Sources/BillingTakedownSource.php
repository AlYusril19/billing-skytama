<?php

namespace App\Services\NotificationCenter\Sources;

use App\Models\BillingTakedownRequest;
use App\Services\Billing\BillingCorrectionService;
use Illuminate\Database\Eloquent\Model;

/** Pengajuan take down / koreksi tagihan pelanggan oleh operator — disetujui admin. */
class BillingTakedownSource extends ApprovalSource
{
    public function key(): string
    {
        return 'billing_takedown';
    }

    public function model(): string
    {
        return BillingTakedownRequest::class;
    }

    public function module(): string
    {
        return 'billing';
    }

    public function permission(): string
    {
        return BillingCorrectionService::PERMISSION;
    }

    /** @param  BillingTakedownRequest  $subject */
    public function title(Model $subject): string
    {
        $customer = $subject->loadMissing('customer:id,name')->customer?->name;

        return 'Take down tagihan '.$subject->invoice_number.($customer ? ' — '.$customer : '');
    }

    /** @param  BillingTakedownRequest  $subject */
    public function body(Model $subject): ?string
    {
        return implode(' · ', [
            $subject->actionLabel(),
            self::money($subject->total_before).' → '.self::money($subject->total_after),
            $subject->reason,
        ]);
    }

    /** @param  BillingTakedownRequest  $subject */
    public function reference(Model $subject): ?string
    {
        return $subject->invoice_number;
    }

    public function reviewUrl(Model $subject): string
    {
        return route('billing-takedowns.index');
    }

    /** @param  BillingTakedownRequest  $subject */
    public function requesterUrl(Model $subject): ?string
    {
        return route('billings.show', $subject->billing_id);
    }

    /** @param  BillingTakedownRequest  $subject */
    public function status(Model $subject): string
    {
        return $subject->status;
    }

    /** @param  BillingTakedownRequest  $subject */
    public function requesterId(Model $subject): ?int
    {
        return $subject->requested_by;
    }

    /** @param  BillingTakedownRequest  $subject */
    public function requesterName(Model $subject): ?string
    {
        return $subject->loadMissing('requester:id,name')->requester?->name;
    }

    /** @param  BillingTakedownRequest  $subject */
    public function decisionTitle(Model $subject, string $status): string
    {
        return 'Take down tagihan '.$subject->invoice_number.($status === 'approved' ? ' disetujui' : ' ditolak');
    }
}
