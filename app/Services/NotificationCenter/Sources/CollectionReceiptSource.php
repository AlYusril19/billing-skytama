<?php

namespace App\Services\NotificationCenter\Sources;

use App\Models\CollectionReceipt;
use Illuminate\Database\Eloquent\Model;

/** Setoran petugas kolektif menunggu pengesahan (FieldService::approve / reject). */
class CollectionReceiptSource extends ApprovalSource
{
    public function key(): string
    {
        return 'collection_receipt';
    }

    public function model(): string
    {
        return CollectionReceipt::class;
    }

    public function module(): string
    {
        return 'collection';
    }

    public function permission(): string
    {
        return 'collection.approve-payment';
    }

    /** @param  CollectionReceipt  $subject */
    public function title(Model $subject): string
    {
        return 'Setoran kolektif '.self::money($subject->amount).' menunggu pengesahan';
    }

    /** @param  CollectionReceipt  $subject */
    public function body(Model $subject): ?string
    {
        $subject->loadMissing('billing.customer:id,name', 'collector:id,name');

        return implode(' · ', array_filter([
            $subject->billing?->customer?->name,
            $subject->billing?->invoice_number,
            CollectionReceipt::METHODS[$subject->payment_method] ?? $subject->payment_method,
            $subject->collector ? 'Petugas '.$subject->collector->name : null,
        ]));
    }

    /** @param  CollectionReceipt  $subject */
    public function reference(Model $subject): ?string
    {
        return $subject->loadMissing('billing')->billing?->invoice_number;
    }

    public function reviewUrl(Model $subject): string
    {
        return route('collection.receipts.index');
    }

    /** @param  CollectionReceipt  $subject */
    public function status(Model $subject): string
    {
        return $subject->status;
    }

    /** @param  CollectionReceipt  $subject */
    public function requesterId(Model $subject): ?int
    {
        return $subject->collector_user_id;
    }

    /** @param  CollectionReceipt  $subject */
    public function requesterName(Model $subject): ?string
    {
        return $subject->loadMissing('collector:id,name')->collector?->name;
    }

    public function requesterUrl(Model $subject): ?string
    {
        return route('collection.my.history');
    }

    /** @param  CollectionReceipt  $subject */
    public function decisionTitle(Model $subject, string $status): string
    {
        return 'Setoran '.self::money($subject->amount).($status === 'approved' ? ' sudah disahkan' : ' ditolak');
    }
}
