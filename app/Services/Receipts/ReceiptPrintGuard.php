<?php

namespace App\Services\Receipts;

use App\Events\NotificationCenter\ApprovalDecided;
use App\Events\NotificationCenter\ApprovalRequested;
use App\Models\CashierReceipt;
use App\Models\CollectionVisit;
use App\Models\Payment;
use App\Models\ReceiptPrint;
use App\Models\ReceiptReprintRequest;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Aturan cetak kwitansi (kasir loket, kwitansi pembayaran admin, kolektif):
 *
 * - Cetak pertama selalu boleh.
 * - Cetak ulang oleh kasir / kolektif / petugas: maksimal LIMIT kali dan hanya
 *   di hari transaksi. Di luar itu wajib persetujuan admin (satu persetujuan = satu cetak).
 * - Pemegang `receipts.reprint` (admin) boleh cetak ulang kapan saja tanpa batas.
 */
class ReceiptPrintGuard
{
    public const LIMIT = 3;

    public const OFFICE_TIMEZONE = 'Asia/Jakarta';

    public const TYPES = [
        'kasir' => CashierReceipt::class,
        'pembayaran' => Payment::class,
        'kolektif' => CollectionVisit::class,
    ];

    private const AUDIT_EVENTS = [
        CashierReceipt::class => ['cashier.receipt_reprinted', 'payments'],
        Payment::class => ['payment.receipt_reprinted', 'payments'],
        CollectionVisit::class => ['collection.kwitansi_reprinted', 'collection'],
    ];

    public function __construct(private AuditLogger $audit) {}

    /**
     * Mencoba membuka kwitansi dalam mode cetak dan mencatatnya bila diizinkan.
     *
     * @return array{allowed: bool, kind: ?string, reprint_no: int, reason: ?string, request: ?ReceiptReprintRequest, remaining: int}
     */
    public function attempt(Model $printable, User $user): array
    {
        return DB::transaction(function () use ($printable, $user) {
            // Kunci baris kwitansi agar dua tab yang dibuka bersamaan tidak sama-sama lolos batas.
            $printable->newQuery()->whereKey($printable->getKey())->lockForUpdate()->first();

            $prints = $this->prints($printable);
            if ($prints->isEmpty()) {
                $this->log($printable, $user, ReceiptPrint::KIND_ORIGINAL, ReceiptPrint::BASIS_FIRST);

                return $this->result(true, ReceiptPrint::KIND_ORIGINAL, 0, null, null, $printable, $user);
            }

            $reprintNo = $prints->where('kind', ReceiptPrint::KIND_REPRINT)->count() + 1;
            $basis = null;
            $request = null;

            if ($user->can('receipts.reprint')) {
                $basis = ReceiptPrint::BASIS_ADMIN;
            } elseif ($this->withinOwnLimit($printable, $prints)) {
                $basis = ReceiptPrint::BASIS_OWN_LIMIT;
            } elseif ($request = $this->approvedRequest($printable, $user)) {
                $basis = ReceiptPrint::BASIS_APPROVED;
                $request->update(['status' => ReceiptReprintRequest::STATUS_USED, 'used_at' => now()]);
            }

            if ($basis === null) {
                return $this->result(false, null, $reprintNo,
                    $this->issuedToday($printable) ? 'limit' : 'expired',
                    $this->latestRequest($printable, $user), $printable, $user);
            }

            $this->log($printable, $user, ReceiptPrint::KIND_REPRINT, $basis, $request);
            [$event, $module] = self::AUDIT_EVENTS[$printable::class];
            $number = $this->number($printable);
            $this->audit->record($event, $module, $printable, null,
                ['receipt_number' => $number, 'reprint_no' => $reprintNo, 'basis' => $basis],
                'Cetak ulang ke-'.$reprintNo.' kwitansi '.$number);

            return $this->result(true, ReceiptPrint::KIND_REPRINT, $reprintNo, null, $request, $printable, $user);
        });
    }

    /**
     * APK kolektif: kwitansi pertama dicetak offline (sebelum tersinkron). Saat cetak ulang
     * pertama lewat server, cetak offline itu dicatat dulu sebagai cetak asli agar cetak
     * berikutnya benar terhitung sebagai cetak ulang. Tidak berbuat apa-apa bila sudah ada catatan.
     */
    public function recordOfflineOriginal(Model $printable, User $user): void
    {
        DB::transaction(function () use ($printable, $user) {
            $printable->newQuery()->whereKey($printable->getKey())->lockForUpdate()->first();
            if ($this->prints($printable)->isEmpty()) {
                $this->log($printable, $user, ReceiptPrint::KIND_ORIGINAL, ReceiptPrint::BASIS_FIRST);
            }
        });
    }

    /** Status cetak untuk tampilan (tanpa mencatat apa pun). */
    public function status(Model $printable, User $user): array
    {
        $prints = $this->prints($printable);

        return [
            'printed' => $prints->isNotEmpty(),
            'reprints' => $prints->where('kind', ReceiptPrint::KIND_REPRINT)->count(),
            'remaining' => $this->remaining($printable, $prints, $user),
            'request' => $this->latestRequest($printable, $user),
        ];
    }

    /** Ajukan persetujuan cetak ulang ke admin. Permintaan yang masih menunggu dipakai ulang. */
    public function request(Model $printable, User $user, string $reason): ReceiptReprintRequest
    {
        $open = ReceiptReprintRequest::query()->whereMorphedTo('printable', $printable)
            ->where('requested_by', $user->id)
            ->whereIn('status', [ReceiptReprintRequest::STATUS_PENDING, ReceiptReprintRequest::STATUS_APPROVED])
            ->latest('id')->first();
        if ($open) {
            return $open;
        }

        $request = ReceiptReprintRequest::create([
            'printable_type' => $printable::class,
            'printable_id' => $printable->getKey(),
            'receipt_number' => $this->number($printable),
            'customer_name' => $this->customerName($printable),
            'requested_by' => $user->id,
            'reason' => $reason,
            'status' => ReceiptReprintRequest::STATUS_PENDING,
        ]);

        $this->audit->record('receipt.reprint_requested', 'payments', $request, null,
            ['receipt_number' => $request->receipt_number, 'reason' => $reason],
            'Minta persetujuan cetak ulang kwitansi '.$request->receipt_number);
        ApprovalRequested::dispatch('reprint_request', $request->id, $user->id);

        return $request;
    }

    public function decide(ReceiptReprintRequest $request, User $admin, bool $approve, ?string $note = null): void
    {
        if ($request->status !== ReceiptReprintRequest::STATUS_PENDING) {
            throw new DomainException('Permintaan ini sudah diproses.');
        }

        $request->update([
            'status' => $approve ? ReceiptReprintRequest::STATUS_APPROVED : ReceiptReprintRequest::STATUS_REJECTED,
            'decided_by' => $admin->id,
            'decided_at' => now(),
            'decision_note' => $note,
        ]);

        $this->audit->record($approve ? 'receipt.reprint_approved' : 'receipt.reprint_rejected', 'payments', $request,
            ['status' => ReceiptReprintRequest::STATUS_PENDING], ['status' => $request->status, 'note' => $note],
            ($approve ? 'Setujui' : 'Tolak').' cetak ulang kwitansi '.$request->receipt_number);
        ApprovalDecided::dispatch('reprint_request', $request->id, $approve ? 'approved' : 'rejected', $admin->id, $note);
    }

    /** Siapa saja yang boleh melihat kwitansi (dan meminta cetak ulang). */
    public function canView(Model $printable, User $user): bool
    {
        return match ($printable::class) {
            CashierReceipt::class => $printable->cashier_user_id === $user->id
                || $user->canAny(['cashier.report', 'payments.view', 'billings.view']),
            Payment::class => $user->canAny(['billings.view', 'payments.view', 'cashier.report']),
            CollectionVisit::class => $printable->collector_user_id === $user->id
                || $user->canAny(['collection.view', 'collection.approve-payment']),
            default => false,
        };
    }

    public function find(string $type, int $id): Model
    {
        $class = self::TYPES[$type] ?? abort(404);

        return $class::query()->findOrFail($id);
    }

    public function typeKey(Model $printable): string
    {
        return array_search($printable::class, self::TYPES, true);
    }

    /** URL untuk mencetak ulang kwitansi ini. */
    public function reprintUrl(Model $printable): string
    {
        return match ($printable::class) {
            CashierReceipt::class => route('cashier.receipt', [$printable, 'ulang' => 1]),
            Payment::class => route('payments.receipt', [$printable, 'ulang' => 1]),
            CollectionVisit::class => route('collection.kwitansi', ['visit' => $printable, 'ulang' => 1]),
        };
    }

    public function number(Model $printable): string
    {
        return match ($printable::class) {
            Payment::class => $printable->receiptNumber(),
            default => (string) $printable->receipt_number,
        };
    }

    public function issuedAt(Model $printable): CarbonInterface
    {
        return match ($printable::class) {
            CashierReceipt::class => $printable->received_at,
            Payment::class => $printable->created_at ?? $printable->payment_date,
            CollectionVisit::class => $printable->visited_at,
        };
    }

    private function customerName(Model $printable): ?string
    {
        return match ($printable::class) {
            CashierReceipt::class => $printable->customer?->name,
            Payment::class => $printable->billing?->customer_name,
            CollectionVisit::class => $printable->assignment?->customer?->name,
        };
    }

    private function issuedToday(Model $printable): bool
    {
        // "Hari itu" menurut jam kantor (WIB), apa pun zona waktu server.
        $tz = self::OFFICE_TIMEZONE;

        return $this->issuedAt($printable)->copy()->setTimezone($tz)->isSameDay(now($tz));
    }

    private function prints(Model $printable)
    {
        return ReceiptPrint::query()->where('printable_type', $printable::class)
            ->where('printable_id', $printable->getKey())->get(['id', 'kind', 'basis']);
    }

    private function withinOwnLimit(Model $printable, $prints): bool
    {
        return $this->issuedToday($printable)
            && $prints->where('basis', ReceiptPrint::BASIS_OWN_LIMIT)->count() < self::LIMIT;
    }

    private function remaining(Model $printable, $prints, User $user): int
    {
        if ($user->can('receipts.reprint')) {
            return PHP_INT_MAX;
        }

        return $this->issuedToday($printable)
            ? max(0, self::LIMIT - $prints->where('basis', ReceiptPrint::BASIS_OWN_LIMIT)->count())
            : 0;
    }

    private function approvedRequest(Model $printable, User $user): ?ReceiptReprintRequest
    {
        return ReceiptReprintRequest::query()->whereMorphedTo('printable', $printable)
            ->where('requested_by', $user->id)->where('status', ReceiptReprintRequest::STATUS_APPROVED)
            ->oldest('id')->lockForUpdate()->first();
    }

    private function latestRequest(Model $printable, User $user): ?ReceiptReprintRequest
    {
        return ReceiptReprintRequest::query()->whereMorphedTo('printable', $printable)
            ->where('requested_by', $user->id)->latest('id')->first();
    }

    private function log(Model $printable, User $user, string $kind, string $basis, ?ReceiptReprintRequest $request = null): void
    {
        ReceiptPrint::create([
            'printable_type' => $printable::class,
            'printable_id' => $printable->getKey(),
            'user_id' => $user->id,
            'kind' => $kind,
            'basis' => $basis,
            'reprint_request_id' => $request?->id,
        ]);
    }

    private function result(bool $allowed, ?string $kind, int $reprintNo, ?string $reason, ?ReceiptReprintRequest $request, Model $printable, User $user): array
    {
        return [
            'allowed' => $allowed,
            'kind' => $kind,
            'reprint_no' => $reprintNo,
            'reason' => $reason,
            'request' => $request,
            'remaining' => $this->remaining($printable, $this->prints($printable), $user),
        ];
    }
}
