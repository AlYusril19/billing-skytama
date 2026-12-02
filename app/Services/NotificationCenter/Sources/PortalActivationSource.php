<?php

namespace App\Services\NotificationCenter\Sources;

use App\Models\CustomerAccount;
use Illuminate\Database\Eloquent\Model;

/** Permintaan aktivasi mandiri akun portal (disetujui lewat undangan; ditolak = akun dihapus). */
class PortalActivationSource extends ApprovalSource
{
    public function key(): string
    {
        return 'portal_activation';
    }

    public function model(): string
    {
        return CustomerAccount::class;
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
        return 'Permintaan aktivasi akun portal pelanggan';
    }

    /** @param  CustomerAccount  $subject */
    public function body(Model $subject): ?string
    {
        return $subject->displayName();
    }

    /** @param  CustomerAccount  $subject */
    public function reference(Model $subject): ?string
    {
        return $subject->loadMissing('customer')->customer?->customer_code;
    }

    public function reviewUrl(Model $subject): string
    {
        return route('portal-admin.index');
    }

    /** @param  CustomerAccount  $subject */
    public function status(Model $subject): string
    {
        return $subject->status === CustomerAccount::STATUS_REQUESTED ? 'pending' : 'approved';
    }

    /** @param  CustomerAccount  $subject */
    public function requesterName(Model $subject): ?string
    {
        return 'Pelanggan '.$subject->displayName();
    }
}
