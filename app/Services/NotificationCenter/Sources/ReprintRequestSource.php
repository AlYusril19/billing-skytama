<?php

namespace App\Services\NotificationCenter\Sources;

use App\Models\ReceiptReprintRequest;
use App\Services\Receipts\ReceiptPrintGuard;
use Illuminate\Database\Eloquent\Model;

/** Permintaan cetak ulang kwitansi di luar batas (ReceiptPrintGuard::decide). */
class ReprintRequestSource extends ApprovalSource
{
    public function key(): string
    {
        return 'reprint_request';
    }

    public function model(): string
    {
        return ReceiptReprintRequest::class;
    }

    public function module(): string
    {
        return 'payments';
    }

    public function permission(): string
    {
        return 'receipts.reprint';
    }

    /** @param  ReceiptReprintRequest  $subject */
    public function title(Model $subject): string
    {
        return 'Permintaan cetak ulang kwitansi '.$subject->receipt_number;
    }

    /** @param  ReceiptReprintRequest  $subject */
    public function body(Model $subject): ?string
    {
        return implode(' · ', array_filter([$subject->customer_name, $subject->reason]));
    }

    /** @param  ReceiptReprintRequest  $subject */
    public function reference(Model $subject): ?string
    {
        return $subject->receipt_number;
    }

    public function reviewUrl(Model $subject): string
    {
        return route('receipts.reprint-requests.index');
    }

    /** @param  ReceiptReprintRequest  $subject */
    public function status(Model $subject): string
    {
        return $subject->status === ReceiptReprintRequest::STATUS_USED ? 'approved' : $subject->status;
    }

    /** @param  ReceiptReprintRequest  $subject */
    public function requesterId(Model $subject): ?int
    {
        return $subject->requested_by;
    }

    /** @param  ReceiptReprintRequest  $subject */
    public function requesterName(Model $subject): ?string
    {
        return $subject->loadMissing('requester:id,name')->requester?->name;
    }

    /** @param  ReceiptReprintRequest  $subject */
    public function requesterUrl(Model $subject): ?string
    {
        $printable = $subject->printable;

        return $printable ? rescue(fn () => app(ReceiptPrintGuard::class)->reprintUrl($printable), null, report: false) : null;
    }

    /** @param  ReceiptReprintRequest  $subject */
    public function decisionTitle(Model $subject, string $status): string
    {
        return 'Cetak ulang kwitansi '.$subject->receipt_number.($status === 'approved' ? ' disetujui' : ' ditolak');
    }
}
