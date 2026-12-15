<?php

namespace App\Services\Mitra;

use App\Events\NotificationCenter\ApprovalDecided;
use App\Events\NotificationCenter\ApprovalRequested;
use App\Models\Billing;
use App\Models\CustomerService;
use App\Models\MitraInvoiceTakedown;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Take down invoice mitra (permintaan pengguna 2026-12-09): invoice mitra satu bulan pemakaian
 * yang BELUM dibayar sama sekali boleh dibatalkan, tetapi harus disetujui superadmin / owner
 * (permission mitras.invoices.takedown). Admin mengajukan dengan alasan; pemegang izin menyetujui / menolak.
 * Pengaju yang sendiri memegang izin itu langsung dijalankan (tercatat disetujui olehnya).
 * Setelah dibatalkan, invoice bulan itu bisa dibuat ulang (nomor invoice lama dipakai lagi).
 */
class MitraTakedownService
{
    public const APPROVE_PERMISSION = 'mitras.invoices.takedown';

    public function __construct(private AuditLogger $audit) {}

    /** @return array<string, mixed> */
    public static function requestRules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:500']];
    }

    /** @return array<string, mixed> */
    public static function decisionRules(): array
    {
        return ['decision_note' => ['nullable', 'string', 'max:500']];
    }

    public static function canApprove(?User $user): bool
    {
        return (bool) $user?->can(self::APPROVE_PERMISSION);
    }

    /**
     * Invoice mitra yang masih aktif (belum batal) di periode $billing.
     *
     * @return Collection<int, Billing>
     */
    public function monthInvoices(Billing $billing): Collection
    {
        return Billing::query()
            ->where('billing_period_id', $billing->billing_period_id)
            ->where('customer_service_id', $billing->customer_service_id)
            ->where('status', '!=', Billing::STATUS_CANCELLED)
            ->withSum('payments', 'amount')
            ->withCount('depositAllocations')
            ->get();
    }

    /** @throws \DomainException ada invoice bulan itu yang sudah (sebagian) dibayar / tidak terbuka */
    private function ensureUnpaid(Collection $invoices): void
    {
        if ($invoices->isEmpty()) {
            throw new \DomainException('Tidak ada invoice aktif bulan itu.');
        }

        foreach ($invoices as $invoice) {
            if ($invoice->status !== Billing::STATUS_UNPAID || $invoice->paidAmount() > 0 || $invoice->deposit_allocations_count > 0) {
                throw new \DomainException("Invoice {$invoice->invoice_number} sudah ada pembayaran / saldo / tidak terbuka; tidak bisa di-take down.");
            }
        }
    }

    public function pendingFor(CustomerService $service): Collection
    {
        return MitraInvoiceTakedown::query()
            ->where('customer_service_id', $service->id)
            ->where('status', MitraInvoiceTakedown::STATUS_PENDING)
            ->with(['requester', 'billingPeriod'])
            ->get();
    }

    /** Ajukan take down invoice satu bulan ($billing = salah satu invoicenya). */
    public function request(Billing $billing, string $reason, User $user): MitraInvoiceTakedown
    {
        $takedown = DB::transaction(function () use ($billing, $reason, $user) {
            $invoices = $this->monthInvoices($billing);
            $this->ensureUnpaid($invoices);

            $exists = MitraInvoiceTakedown::query()
                ->where('customer_service_id', $billing->customer_service_id)
                ->where('billing_period_id', $billing->billing_period_id)
                ->where('status', MitraInvoiceTakedown::STATUS_PENDING)
                ->exists();
            if ($exists) {
                throw new \DomainException('Sudah ada permintaan take down invoice bulan ini yang menunggu persetujuan.');
            }

            return MitraInvoiceTakedown::create([
                'customer_service_id' => $billing->customer_service_id,
                'billing_period_id' => $billing->billing_period_id,
                'billing_ids' => $invoices->pluck('id')->all(),
                'invoice_numbers' => $invoices->pluck('invoice_number')->implode(', '),
                'total_amount' => $invoices->sum('total_amount'),
                'reason' => $reason,
                'status' => MitraInvoiceTakedown::STATUS_PENDING,
                'requested_by' => $user->id,
            ]);
        });

        $this->audit->record('mitra.invoice_takedown_requested', 'billing', $takedown, null,
            ['invoices' => $takedown->invoice_numbers, 'reason' => $reason], $takedown->invoice_numbers);

        // Pengaju yang memegang izin persetujuan: langsung dijalankan.
        if (self::canApprove($user)) {
            return $this->approve($takedown, $user, 'Diajukan & disetujui sendiri.');
        }

        // Notification Center: tugas persetujuan untuk pemegang mitras.invoices.takedown (superadmin / owner).
        ApprovalRequested::dispatch('mitra_takedown', $takedown->id, $user->id);

        return $takedown;
    }

    /** Setujui: semua invoice aktif bulan itu dibatalkan (dicek ulang belum ada pembayaran). */
    public function approve(MitraInvoiceTakedown $takedown, User $user, ?string $note = null): MitraInvoiceTakedown
    {
        $this->ensureApprover($user);

        DB::transaction(function () use ($takedown, $user, $note) {
            $locked = MitraInvoiceTakedown::query()->whereKey($takedown->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== MitraInvoiceTakedown::STATUS_PENDING) {
                throw new \DomainException('Permintaan ini sudah diputuskan.');
            }

            $any = Billing::query()->whereIn('id', $locked->billing_ids)->first();
            $invoices = $any ? $this->monthInvoices($any) : collect();
            $this->ensureUnpaid($invoices);

            foreach ($invoices as $invoice) {
                Billing::query()->whereKey($invoice->id)->lockForUpdate()->first()?->update([
                    'status' => Billing::STATUS_CANCELLED,
                    'updated_by' => $user->id,
                ]);
            }

            $locked->update([
                'status' => MitraInvoiceTakedown::STATUS_APPROVED,
                'decided_by' => $user->id,
                'decided_at' => now(),
                'decision_note' => $note,
                'invoice_numbers' => $invoices->pluck('invoice_number')->implode(', '),
            ]);
        });

        $takedown->refresh();
        $this->audit->record('mitra.invoice_takedown_approved', 'billing', $takedown, ['status' => 'unpaid'],
            ['status' => 'cancelled', 'invoices' => $takedown->invoice_numbers, 'reason' => $takedown->reason, 'note' => $note],
            $takedown->invoice_numbers);
        ApprovalDecided::dispatch('mitra_takedown', $takedown->id, 'approved', $user->id, $note);

        return $takedown;
    }

    public function reject(MitraInvoiceTakedown $takedown, User $user, ?string $note = null): MitraInvoiceTakedown
    {
        $this->ensureApprover($user);

        if ($takedown->status !== MitraInvoiceTakedown::STATUS_PENDING) {
            throw new \DomainException('Permintaan ini sudah diputuskan.');
        }

        $takedown->update([
            'status' => MitraInvoiceTakedown::STATUS_REJECTED,
            'decided_by' => $user->id,
            'decided_at' => now(),
            'decision_note' => $note,
        ]);
        $this->audit->record('mitra.invoice_takedown_rejected', 'billing', $takedown, null,
            ['invoices' => $takedown->invoice_numbers, 'note' => $note], $takedown->invoice_numbers);
        ApprovalDecided::dispatch('mitra_takedown', $takedown->id, 'rejected', $user->id, $note);

        return $takedown;
    }

    private function ensureApprover(User $user): void
    {
        if (! self::canApprove($user)) {
            throw new \DomainException('Take down invoice mitra harus disetujui superadmin / owner.');
        }
    }
}
