<?php

namespace App\Services\NotificationCenter\Sources;

use App\Models\MitraInvoiceTakedown;
use App\Services\Mitra\MitraTakedownService;
use Illuminate\Database\Eloquent\Model;

/** Permintaan take down (batalkan) invoice mitra satu bulan — disetujui superadmin / owner. */
class MitraTakedownSource extends ApprovalSource
{
    public function key(): string
    {
        return 'mitra_takedown';
    }

    public function model(): string
    {
        return MitraInvoiceTakedown::class;
    }

    public function module(): string
    {
        return 'billing';
    }

    public function permission(): string
    {
        return MitraTakedownService::APPROVE_PERMISSION;
    }

    /** @param  MitraInvoiceTakedown  $subject */
    public function title(Model $subject): string
    {
        $mitra = $subject->loadMissing('customerService.customer:id,name')->customerService?->customer?->name;

        return 'Take down invoice mitra'.($mitra ? ' '.$mitra : '').' — '.$subject->invoice_numbers;
    }

    /** @param  MitraInvoiceTakedown  $subject */
    public function body(Model $subject): ?string
    {
        return implode(' · ', array_filter([
            $subject->loadMissing('billingPeriod')->billingPeriod?->code,
            self::money($subject->total_amount),
            $subject->reason,
        ]));
    }

    /** @param  MitraInvoiceTakedown  $subject */
    public function reference(Model $subject): ?string
    {
        return $subject->invoice_numbers;
    }

    /** @param  MitraInvoiceTakedown  $subject */
    public function reviewUrl(Model $subject): string
    {
        return route('mitras.show', $subject->customer_service_id);
    }

    /** @param  MitraInvoiceTakedown  $subject */
    public function status(Model $subject): string
    {
        return $subject->status;
    }

    /** @param  MitraInvoiceTakedown  $subject */
    public function requesterId(Model $subject): ?int
    {
        return $subject->requested_by;
    }

    /** @param  MitraInvoiceTakedown  $subject */
    public function requesterName(Model $subject): ?string
    {
        return $subject->loadMissing('requester:id,name')->requester?->name;
    }

    /** @param  MitraInvoiceTakedown  $subject */
    public function decisionTitle(Model $subject, string $status): string
    {
        return 'Take down invoice '.$subject->invoice_numbers.($status === 'approved' ? ' disetujui (invoice dibatalkan)' : ' ditolak');
    }
}
