<?php

namespace App\Services\NotificationCenter\Sources;

use App\Models\CustomerChangeRequest;
use Illuminate\Database\Eloquent\Model;

/** Permintaan ubah data dari portal pelanggan (ChangeRequestService::approve / reject). */
class PortalChangeSource extends ApprovalSource
{
    public function key(): string
    {
        return 'portal_change';
    }

    public function model(): string
    {
        return CustomerChangeRequest::class;
    }

    public function module(): string
    {
        return 'portal';
    }

    public function permission(): string
    {
        return 'portal.manage';
    }

    public function title(Model $subject): string
    {
        return 'Permintaan ubah data dari portal pelanggan';
    }

    /** @param  CustomerChangeRequest  $subject */
    public function body(Model $subject): ?string
    {
        $fields = array_map(fn ($f) => CustomerChangeRequest::FIELDS[$f] ?? $f, array_keys((array) $subject->new_values));

        return implode(' · ', array_filter([
            $subject->loadMissing('customer')->customer?->name,
            $fields ? 'Ubah '.implode(', ', $fields) : null,
            $subject->reason,
        ]));
    }

    /** @param  CustomerChangeRequest  $subject */
    public function reference(Model $subject): ?string
    {
        return $subject->loadMissing('customer')->customer?->customer_code;
    }

    public function reviewUrl(Model $subject): string
    {
        return route('portal-admin.index');
    }

    /** @param  CustomerChangeRequest  $subject */
    public function status(Model $subject): string
    {
        return $subject->status;
    }

    /** @param  CustomerChangeRequest  $subject */
    public function requesterName(Model $subject): ?string
    {
        $customer = $subject->loadMissing('customer')->customer;

        return $customer ? 'Pelanggan '.$customer->name : 'Pelanggan';
    }
}
