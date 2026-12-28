<?php

namespace App\Services\NotificationCenter\Sources;

use App\Models\PaymentCancellation;
use App\Services\Payment\PaymentCancellationService;
use Illuminate\Database\Eloquent\Model;

/** Pembatalan transaksi mitra yang salah catat (uang masuk & keluar) — disetujui superadmin / owner. */
class PaymentCancellationSource extends ApprovalSource
{
    public function key(): string
    {
        return 'payment_cancellation';
    }

    public function model(): string
    {
        return PaymentCancellation::class;
    }

    public function module(): string
    {
        return 'payments';
    }

    public function permission(): string
    {
        return PaymentCancellationService::APPROVE_PERMISSION;
    }

    public function priority(Model $subject): string
    {
        return 'high';
    }

    /** @param  PaymentCancellation  $subject */
    public function title(Model $subject): string
    {
        $customer = $subject->loadMissing('customer:id,name')->customer?->name;

        return 'Batalkan '.lcfirst($subject->kindLabel()).' '.$subject->invoice_number.($customer ? ' — '.$customer : '');
    }

    /** @param  PaymentCancellation  $subject */
    public function body(Model $subject): ?string
    {
        return implode(' · ', array_filter([
            self::money($subject->amount),
            $subject->methodLabel(),
            $subject->payment_date?->format('d/m/Y'),
            $subject->reason,
        ]));
    }

    /** @param  PaymentCancellation  $subject */
    public function reference(Model $subject): ?string
    {
        return $subject->invoice_number;
    }

    /** @param  PaymentCancellation  $subject */
    public function reviewUrl(Model $subject): string
    {
        return route('payment-cancellations.index');
    }

    /** @param  PaymentCancellation  $subject */
    public function status(Model $subject): string
    {
        return $subject->status;
    }

    /** @param  PaymentCancellation  $subject */
    public function requesterId(Model $subject): ?int
    {
        return $subject->requested_by;
    }

    /** @param  PaymentCancellation  $subject */
    public function requesterName(Model $subject): ?string
    {
        return $subject->loadMissing('requester:id,name')->requester?->name;
    }

    /** @param  PaymentCancellation  $subject */
    public function decisionTitle(Model $subject, string $status): string
    {
        return 'Pembatalan '.lcfirst($subject->kindLabel()).' '.$subject->invoice_number.($status === 'approved' ? ' disetujui' : ' ditolak');
    }
}
