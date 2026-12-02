<?php

namespace App\Services\NotificationCenter\Sources;

use App\Models\NetworkAction;
use Illuminate\Database\Eloquent\Model;

/** Suspend / restore jaringan yang menunggu persetujuan (NetworkActionService::approve / cancel). */
class NetworkActionSource extends ApprovalSource
{
    public function key(): string
    {
        return 'network_action';
    }

    public function model(): string
    {
        return NetworkAction::class;
    }

    public function module(): string
    {
        return 'network';
    }

    public function permission(): string
    {
        return 'network.actions.approve';
    }

    /** @param  NetworkAction  $subject */
    public function title(Model $subject): string
    {
        return $subject->typeLabel().' '.$this->reference($subject).' menunggu persetujuan';
    }

    /** @param  NetworkAction  $subject */
    public function body(Model $subject): ?string
    {
        $subject->loadMissing('service.customer:id,name');

        return implode(' · ', array_filter([
            $subject->service?->customer?->name,
            'PPPoE '.$subject->pppoe_username,
            $subject->sourceLabel(),
            $subject->reason,
        ]));
    }

    /** @param  NetworkAction  $subject */
    public function reference(Model $subject): ?string
    {
        return $subject->loadMissing('service')->service?->service_number;
    }

    public function reviewUrl(Model $subject): string
    {
        return route('network.actions.show', $subject);
    }

    /** @param  NetworkAction  $subject */
    public function status(Model $subject): string
    {
        return match ($subject->status) {
            NetworkAction::STATUS_PENDING_APPROVAL => 'pending',
            NetworkAction::STATUS_CANCELLED => 'cancelled',
            default => 'approved',
        };
    }

    /** @param  NetworkAction  $subject */
    public function requesterId(Model $subject): ?int
    {
        return $subject->requested_by;
    }

    /** @param  NetworkAction  $subject */
    public function requesterName(Model $subject): ?string
    {
        return $subject->loadMissing('requester:id,name')->requester?->name ?? 'Sistem';
    }

    /** Pengaju yang juga berhak menyetujui tetap menerima tugasnya (alur jaringan tidak melarang). */
    public function excludedApproverIds(Model $subject): array
    {
        return [];
    }

    /** @param  NetworkAction  $subject */
    public function decisionTitle(Model $subject, string $status): string
    {
        return $subject->typeLabel().' '.$this->reference($subject).($status === 'approved' ? ' disetujui' : ' dibatalkan');
    }
}
