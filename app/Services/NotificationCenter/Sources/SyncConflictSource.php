<?php

namespace App\Services\NotificationCenter\Sources;

use App\Models\CollectionSyncItem;
use Illuminate\Database\Eloquent\Model;

/** Transaksi offline petugas yang masuk pemeriksaan (OfflineSyncService::resolve). */
class SyncConflictSource extends ApprovalSource
{
    public function key(): string
    {
        return 'sync_conflict';
    }

    public function model(): string
    {
        return CollectionSyncItem::class;
    }

    public function module(): string
    {
        return 'collection';
    }

    public function permission(): string
    {
        return 'collection.approve-payment';
    }

    public function title(Model $subject): string
    {
        return 'Data offline petugas perlu diperiksa';
    }

    /** @param  CollectionSyncItem  $subject */
    public function body(Model $subject): ?string
    {
        $subject->loadMissing('user:id,name');

        return implode(' · ', array_filter([
            $subject->conflictLabel(),
            $subject->amount !== null ? self::money($subject->amount) : null,
            $subject->user ? 'Petugas '.$subject->user->name : null,
        ]));
    }

    /** @param  CollectionSyncItem  $subject */
    public function reference(Model $subject): ?string
    {
        return $subject->payload['client_receipt_code'] ?? ('SYNC-'.$subject->id);
    }

    public function reviewUrl(Model $subject): string
    {
        return route('collection.sync.index');
    }

    /** @param  CollectionSyncItem  $subject */
    public function status(Model $subject): string
    {
        return $subject->resolved_at === null && $subject->status === CollectionSyncItem::STATUS_CONFLICT ? 'pending' : 'resolved';
    }

    public function priority(Model $subject): string
    {
        return 'high';
    }

    /** @param  CollectionSyncItem  $subject */
    public function requesterId(Model $subject): ?int
    {
        return $subject->user_id;
    }

    /** @param  CollectionSyncItem  $subject */
    public function requesterName(Model $subject): ?string
    {
        return $subject->loadMissing('user:id,name')->user?->name;
    }

    public function requesterUrl(Model $subject): ?string
    {
        return route('collection.my.history');
    }

    public function decisionTitle(Model $subject, string $status): string
    {
        return 'Data offline Anda sudah diperiksa admin';
    }
}
