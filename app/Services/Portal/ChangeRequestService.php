<?php

namespace App\Services\Portal;

use App\Events\NotificationCenter\ApprovalDecided;
use App\Events\NotificationCenter\ApprovalRequested;
use App\Models\CustomerAccount;
use App\Models\CustomerChangeRequest;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Notification\NotificationService;
use App\Services\Notification\PortalNotifier;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Permintaan ubah data dari portal. No. HP (dipakai login & WhatsApp) dan alamat
 * pemasangan baru berubah setelah disetujui admin. Identitas (nama, NIK) dan
 * kepemilikan layanan tidak bisa diajukan dari portal — hubungi admin.
 */
class ChangeRequestService
{
    public function __construct(
        private AuditLogger $audit,
        private PortalNotifier $notifier,
    ) {}

    public static function rules(): array
    {
        return [
            'phone' => ['nullable', 'string', 'regex:/^[0-9+\-\s]{9,20}$/'],
            'address' => ['nullable', 'string', 'max:500'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @throws ValidationException tidak ada perubahan / sudah ada permintaan menunggu */
    public function submit(CustomerAccount $account, array $data): CustomerChangeRequest
    {
        $customer = $account->customer;
        $new = [];

        if (filled($data['phone'] ?? null)) {
            if (NotificationService::normalizePhone($data['phone']) === null) {
                throw ValidationException::withMessages(['phone' => 'No. HP tidak valid.']);
            }

            if (NotificationService::normalizePhone($data['phone']) !== NotificationService::normalizePhone($customer->phone)) {
                $new['phone'] = trim($data['phone']);
            }
        }

        if (filled($data['address'] ?? null) && trim($data['address']) !== trim((string) $customer->address)) {
            $new['address'] = trim($data['address']);
        }

        if ($new === []) {
            throw ValidationException::withMessages(['phone' => 'Isi minimal satu data yang berbeda dari data sekarang.']);
        }

        return DB::transaction(function () use ($account, $customer, $new, $data) {
            $pending = CustomerChangeRequest::query()->where('customer_id', $customer->id)
                ->where('status', CustomerChangeRequest::STATUS_PENDING)->lockForUpdate()->exists();

            if ($pending) {
                throw ValidationException::withMessages(['phone' => 'Masih ada permintaan yang menunggu persetujuan admin.']);
            }

            $request = CustomerChangeRequest::create([
                'customer_id' => $customer->id,
                'customer_account_id' => $account->id,
                'old_values' => array_intersect_key($customer->only(array_keys(CustomerChangeRequest::FIELDS)), $new),
                'new_values' => $new,
                'reason' => $data['reason'] ?? null,
                'status' => CustomerChangeRequest::STATUS_PENDING,
            ]);

            $this->audit->record('portal.change_requested', 'portal', $request, $request->old_values, $new, $customer->customer_code);
            DB::afterCommit(fn () => rescue(fn () => $this->notifier->changeRequested($request->load('customer')), report: false));
            ApprovalRequested::dispatch('portal_change', $request->id, null);

            return $request;
        });
    }

    public function cancel(CustomerAccount $account, CustomerChangeRequest $request): void
    {
        if ($request->customer_id !== $account->customer_id || ! $request->isPending()) {
            throw new DomainException('Permintaan ini tidak dapat dibatalkan.');
        }

        $request->update(['status' => CustomerChangeRequest::STATUS_CANCELLED]);
        $this->audit->record('portal.change_cancelled', 'portal', $request, null, null, $account->customer?->customer_code);
        ApprovalDecided::dispatch('portal_change', $request->id, 'cancelled', null);
    }

    /** Setujui: data customer diperbarui (tercatat juga di audit customer). */
    public function approve(CustomerChangeRequest $request, User $admin, ?string $note = null): void
    {
        DB::transaction(function () use ($request, $admin, $note) {
            $locked = CustomerChangeRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isPending()) {
                throw new DomainException('Permintaan ini sudah diproses.');
            }

            $customer = $locked->customer;

            if (! $customer || $customer->trashed()) {
                throw new DomainException('Customer sudah diarsipkan.');
            }

            $customer->update(array_intersect_key($locked->new_values, CustomerChangeRequest::FIELDS));
            $locked->update([
                'status' => CustomerChangeRequest::STATUS_APPROVED,
                'review_note' => $note,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            $this->audit->record('portal.change_approved', 'portal', $locked, $locked->old_values, $locked->new_values, $customer->customer_code);
            ApprovalDecided::dispatch('portal_change', $locked->id, 'approved', $admin->id, $note);
            $request->setRawAttributes($locked->getAttributes(), true);
        });

        rescue(fn () => $this->notifier->changeReviewed($request->fresh(['account.customer'])), report: false);
    }

    public function reject(CustomerChangeRequest $request, User $admin, string $note): void
    {
        $changed = CustomerChangeRequest::query()->whereKey($request->id)
            ->where('status', CustomerChangeRequest::STATUS_PENDING)
            ->update([
                'status' => CustomerChangeRequest::STATUS_REJECTED,
                'review_note' => $note,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'updated_at' => now(),
            ]);

        if ($changed === 0) {
            throw new DomainException('Permintaan ini sudah diproses.');
        }

        $this->audit->record('portal.change_rejected', 'portal', $request, null, null, $request->customer?->customer_code, ['note' => $note]);
        ApprovalDecided::dispatch('portal_change', $request->id, 'rejected', $admin->id, $note);
        rescue(fn () => $this->notifier->changeReviewed($request->fresh(['account.customer'])), report: false);
    }
}
