<?php

namespace App\Services\NotificationCenter\Sources;

use App\Models\CustomerCompensation;
use Illuminate\Database\Eloquent\Model;

/** Pengajuan kompensasi (CompensationService::approve / cancel). */
class CompensationSource extends ApprovalSource
{
    public function key(): string
    {
        return 'compensation';
    }

    public function model(): string
    {
        return CustomerCompensation::class;
    }

    public function module(): string
    {
        return 'compensations';
    }

    public function permission(): string
    {
        return 'compensations.approve';
    }

    /** @param  CustomerCompensation  $subject */
    public function title(Model $subject): string
    {
        return 'Kompensasi '.self::money($subject->amount).' menunggu persetujuan';
    }

    /** @param  CustomerCompensation  $subject */
    public function body(Model $subject): ?string
    {
        $subject->loadMissing('customer:id,name', 'service');

        return implode(' · ', array_filter([$subject->customer?->name, $subject->service?->service_number, $subject->reason]));
    }

    /** @param  CustomerCompensation  $subject */
    public function reference(Model $subject): ?string
    {
        return $subject->compensation_number;
    }

    public function reviewUrl(Model $subject): string
    {
        return route('compensations.show', $subject);
    }

    /** @param  CustomerCompensation  $subject */
    public function status(Model $subject): string
    {
        return match ($subject->status) {
            CustomerCompensation::STATUS_PENDING => 'pending',
            CustomerCompensation::STATUS_CANCELLED => 'cancelled',
            default => 'approved',
        };
    }

    /** @param  CustomerCompensation  $subject */
    public function requesterId(Model $subject): ?int
    {
        return $subject->created_by;
    }

    /** @param  CustomerCompensation  $subject */
    public function requesterName(Model $subject): ?string
    {
        return $subject->loadMissing('creator:id,name')->creator?->name;
    }

    /** Pengaju kompensasi yang juga berhak menyetujui tetap menerima tugasnya (alur kompensasi tidak melarang). */
    public function excludedApproverIds(Model $subject): array
    {
        return [];
    }

    /** @param  CustomerCompensation  $subject */
    public function decisionTitle(Model $subject, string $status): string
    {
        return 'Kompensasi '.$subject->compensation_number.($status === 'approved' ? ' disetujui' : ' dibatalkan');
    }
}
