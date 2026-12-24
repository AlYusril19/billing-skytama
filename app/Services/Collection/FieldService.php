<?php

namespace App\Services\Collection;

use App\Events\NotificationCenter\ApprovalDecided;
use App\Events\NotificationCenter\ApprovalRequested;
use App\Models\Billing;
use App\Models\CollectionAssignment;
use App\Models\CollectionReceipt;
use App\Models\CollectionVisit;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Payment\PaymentService;
use App\Services\Receipts\ReceiptPrintGuard;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pekerjaan lapangan petugas: hasil kunjungan & setoran, serta pengesahan setoran.
 *
 * - Kunjungan hanya mengubah status tindak lanjut penugasan; billing & layanan tidak berubah.
 * - Setoran berstatus pending dan BELUM mengubah billing. Saat disahkan, pembayaran
 *   dibuat lewat PaymentService::record() (mekanisme Payment existing) dan baru saat
 *   itu billing bisa menjadi lunas.
 * - Pencegahan ganda: total setoran pending per billing tidak boleh melebihi
 *   outstanding; satu setoran hanya bisa menjadi satu Payment (payment_id unik,
 *   baris dikunci saat disahkan); petugas tidak boleh mengesahkan setorannya sendiri.
 */
class FieldService
{
    public const PROOF_DISK = 'local';

    public function __construct(
        private PaymentService $payments,
        private AuditLogger $audit,
    ) {}

    /** Penugasan aktif milik user (selain itu 403/422). */
    public function ensureOwnActive(CollectionAssignment $assignment, User $user): void
    {
        if ($assignment->collector_user_id !== $user->id) {
            throw new AuthorizationException('Pelanggan ini bukan tugas Anda.');
        }
        if (! $assignment->isActive()) {
            throw new DomainException('Penugasan ini sudah tidak aktif (dipindahkan atau ditutup).');
        }
    }

    /**
     * Laporan penagihan satu langkah (form cepat petugas).
     *
     * outcome = paid     → nominal dibagi ke tagihan tertua dulu (setoran pending per tagihan),
     *                      kunjungan otomatis "Berhasil ditagih" bila lunas, atau "Membayar
     *                      sebagian" (alasan wajib) bila nominal kurang dari sisa tagihan.
     *                      Kunjungan mendapat nomor kwitansi untuk dicetak.
     * outcome = not_paid → kunjungan dengan status tidak bayar (tidak di tempat, belum bisa
     *                      bayar, minta perpanjangan, perlu admin, sudah dikunjungi).
     * Billing tetap tidak berubah sampai setoran disahkan admin.
     *
     * $meta (sinkronisasi offline): visited_at (waktu perangkat), client_uuid, device_recorded_at,
     * server_received_at, channel — lihat OfflineSyncService. Kosong = laporan web/API langsung.
     *
     * @param  array{outcome: string, amount?: numeric, received_at?: string, payment_method?: string, status?: string, reason?: ?string, notes?: ?string, promised_date?: ?string}  $data
     * @param  array<string, mixed>  $meta
     */
    public function report(CollectionAssignment $assignment, User $user, array $data, ?UploadedFile $proof = null, array $meta = []): CollectionVisit
    {
        $this->ensureOwnActive($assignment, $user);

        if ($data['outcome'] !== 'paid') {
            return $this->recordVisit($assignment, $user, $data, $meta);
        }

        $path = $proof ? $proof->storeAs('collection-receipts/'.now()->format('Y/m'), Str::random(32).'.'.$proof->guessExtension(), self::PROOF_DISK) : null;

        try {
            return DB::transaction(function () use ($assignment, $user, $data, $path, $meta) {
                // Kunci tagihan (tertua dulu) agar dua setoran bersamaan tidak melebihi sisa.
                $available = $this->availableFor($assignment, true);
                $totalAvailable = round($available->sum(), 2);
                $amount = round((float) $data['amount'], 2);

                if ($amount <= 0 || $amount > $totalAvailable) {
                    throw ValidationException::withMessages(['amount' => 'Nominal harus antara 1 dan sisa tagihan yang belum disetor (Rp'
                        .number_format($totalAvailable, 0, ',', '.').').']);
                }

                $paidOff = $amount >= $totalAvailable;
                $reason = trim((string) ($data['reason'] ?? ''));
                if (! $paidOff && $reason === '') {
                    throw ValidationException::withMessages(['reason' => 'Pembayaran tidak sesuai tagihan (kurang Rp'
                        .number_format($totalAvailable - $amount, 0, ',', '.').'). Isi alasannya.']);
                }

                $visit = $assignment->visits()->create(self::visitMeta($meta) + [
                    'collector_user_id' => $user->id,
                    'status' => $paidOff ? 'collected' : 'partial',
                    'visited_at' => $meta['visited_at'] ?? now(),
                    'notes' => trim(($paidOff ? 'Sudah dikunjungi dan bayar lunas.' : 'Sudah dikunjungi, membayar sebagian.').' '.($data['notes'] ?? '')),
                    'reason' => $paidOff ? null : $reason,
                    'promised_date' => $paidOff ? null : ($data['promised_date'] ?? null),
                ]);
                $visit->update(['receipt_number' => 'KW-'.$visit->visited_at->format('Ymd').'-'.str_pad((string) $visit->id, 6, '0', STR_PAD_LEFT)]);

                // Bagi nominal ke tagihan tertua dulu: satu setoran per tagihan.
                $left = $amount;
                foreach ($available as $billingId => $open) {
                    if ($left <= 0) {
                        break;
                    }
                    $take = min($left, $open);
                    $receipt = CollectionReceipt::create(PaymentService::bankFields($data) + [
                        'assignment_id' => $assignment->id,
                        'visit_id' => $visit->id,
                        'billing_id' => $billingId,
                        'collector_user_id' => $user->id,
                        'amount' => $take,
                        'received_at' => $data['received_at'],
                        'device_recorded_at' => $meta['device_recorded_at'] ?? null,
                        'payment_method' => $data['payment_method'],
                        'notes' => 'Kwitansi '.$visit->receipt_number.($visit->client_receipt_code ? ' (lapangan '.$visit->client_receipt_code.')' : ''),
                        'proof_path' => $path,
                        'status' => CollectionReceipt::STATUS_PENDING,
                    ]);
                    // Notification Center: dikirim setelah commit (dibuang bila transaksi gagal).
                    ApprovalRequested::dispatch('collection_receipt', $receipt->id, $user->id);
                    $left = round($left - $take, 2);
                }

                $this->touchLastVisit($assignment, $visit);

                return $visit;
            });
        } catch (\Throwable $e) {
            $path && Storage::disk(self::PROOF_DISK)->delete($path);
            throw $e;
        }
    }

    /**
     * @param  array{status: string, notes?: ?string, reason?: ?string, promised_date?: ?string}  $data
     * @param  array<string, mixed>  $meta  lihat report()
     */
    public function recordVisit(CollectionAssignment $assignment, User $user, array $data, array $meta = []): CollectionVisit
    {
        $this->ensureOwnActive($assignment, $user);

        return DB::transaction(function () use ($assignment, $user, $data, $meta) {
            $visit = $assignment->visits()->create(self::visitMeta($meta) + [
                'collector_user_id' => $user->id,
                'status' => $data['status'],
                'visited_at' => $meta['visited_at'] ?? now(),
                'notes' => $data['notes'] ?? null,
                'reason' => $data['reason'] ?? null,
                'promised_date' => $data['promised_date'] ?? null,
            ]);
            $this->touchLastVisit($assignment, $visit);

            return $visit;
        });
    }

    /**
     * Sisa yang masih bisa disetor per tagihan belum lunas (tertua dulu):
     * outstanding terbaru dikurangi setoran pending. Kosong bila semua sudah lunas / tersetor.
     *
     * @return Collection<int, float> billing_id => sisa
     */
    public function availableFor(CollectionAssignment $assignment, bool $lock = false)
    {
        $billings = Billing::whereIn('id', $assignment->billings()->pluck('billings.id'))
            ->where('status', Billing::STATUS_UNPAID)
            ->orderBy('period_start')->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get();

        $pending = CollectionReceipt::whereIn('billing_id', $billings->pluck('id'))->where('status', CollectionReceipt::STATUS_PENDING)
            ->selectRaw('billing_id, SUM(amount) as total')->groupBy('billing_id')->pluck('total', 'billing_id');

        return $billings->mapWithKeys(fn (Billing $b) => [$b->id => max(0, round($b->outstandingAmount() - (float) ($pending[$b->id] ?? 0), 2))])
            ->filter(fn ($v) => $v > 0);
    }

    /**
     * Status kunjungan terakhir penugasan. Kunjungan offline yang tersinkron belakangan
     * tetapi dicatat lebih dulu di perangkat tidak menimpa kunjungan yang lebih baru.
     */
    private function touchLastVisit(CollectionAssignment $assignment, CollectionVisit $visit): void
    {
        if ($assignment->last_visit_at === null || $visit->visited_at->greaterThanOrEqualTo($assignment->last_visit_at)) {
            $assignment->update(['last_visit_status' => $visit->status, 'last_visit_at' => $visit->visited_at]);
        }
    }

    /** Kolom kunjungan dari sinkronisasi offline. */
    private static function visitMeta(array $meta): array
    {
        return array_intersect_key($meta, array_flip(['client_uuid', 'client_receipt_code', 'device_recorded_at', 'server_received_at', 'channel', 'latitude', 'longitude', 'location_accuracy', 'location_at']));
    }

    /** @param  array{billing_id: int, amount: numeric, received_at: string, payment_method: string, reference_number?: ?string, notes?: ?string}  $data */
    public function submitReceipt(CollectionAssignment $assignment, User $user, array $data, ?UploadedFile $proof = null): CollectionReceipt
    {
        $this->ensureOwnActive($assignment, $user);

        if (! $assignment->billings()->whereKey($data['billing_id'])->exists()) {
            throw ValidationException::withMessages(['billing_id' => 'Billing tidak termasuk dalam tugas penagihan ini.']);
        }

        $path = $proof ? $proof->storeAs('collection-receipts/'.now()->format('Y/m'), Str::random(32).'.'.$proof->guessExtension(), self::PROOF_DISK) : null;

        try {
            return DB::transaction(function () use ($assignment, $user, $data, $path) {
                /** @var Billing $billing */
                $billing = Billing::whereKey($data['billing_id'])->lockForUpdate()->firstOrFail();
                if ($billing->status !== Billing::STATUS_UNPAID) {
                    throw ValidationException::withMessages(['billing_id' => 'Billing ini sudah lunas atau dibatalkan.']);
                }

                $pending = (float) CollectionReceipt::where('billing_id', $billing->id)->where('status', CollectionReceipt::STATUS_PENDING)->sum('amount');
                $available = round($billing->outstandingAmount() - $pending, 2);
                $amount = round((float) $data['amount'], 2);
                if ($amount <= 0 || $amount > $available) {
                    throw ValidationException::withMessages(['amount' => 'Nominal harus antara 1 dan sisa tagihan yang belum disetor (Rp'
                        .number_format(max(0, $available), 0, ',', '.').').']);
                }

                $receipt = CollectionReceipt::create(PaymentService::bankFields($data) + [
                    'assignment_id' => $assignment->id,
                    'billing_id' => $billing->id,
                    'collector_user_id' => $user->id,
                    'amount' => $amount,
                    'received_at' => $data['received_at'],
                    'payment_method' => $data['payment_method'],
                    'reference_number' => $data['reference_number'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'proof_path' => $path,
                    'status' => CollectionReceipt::STATUS_PENDING,
                ]);
                ApprovalRequested::dispatch('collection_receipt', $receipt->id, $user->id);

                return $receipt;
            });
        } catch (\Throwable $e) {
            $path && Storage::disk(self::PROOF_DISK)->delete($path);
            throw $e;
        }
    }

    /** Sahkan setoran → Payment existing. $cashAccountId: kas penerima setoran tunai (kosong = kas bawaan). */
    public function approve(CollectionReceipt $receipt, User $actor, ?string $note = null, ?int $cashAccountId = null): CollectionReceipt
    {
        if ($receipt->collector_user_id === $actor->id) {
            throw new DomainException('Setoran tidak boleh disahkan oleh petugas yang mencatatnya.');
        }

        return DB::transaction(function () use ($receipt, $actor, $note, $cashAccountId) {
            $locked = CollectionReceipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== CollectionReceipt::STATUS_PENDING) {
                throw new DomainException('Setoran ini sudah diproses ('.CollectionReceipt::STATUSES[$locked->status].').');
            }

            try {
                $payment = $this->payments->record($locked->billing, [
                    'amount' => $locked->amount,
                    'payment_date' => $locked->received_at->toDateString(),
                    'payment_method' => $locked->payment_method,
                    'reference_number' => $locked->reference_number ?? $locked->visit?->receipt_number,
                    // Info bank setoran transfer diteruskan ke Payment existing.
                    'sender_bank' => $locked->sender_bank,
                    'sender_bank_name' => $locked->sender_bank_name,
                    'sender_account_number' => $locked->sender_account_number,
                    'sender_account_name' => $locked->sender_account_name,
                    'destination_account_id' => $locked->destination_account_id,
                    'cash_account_id' => $cashAccountId,
                    // Uang tunai kolektor baru masuk kas perusahaan saat disahkan.
                    'book_date' => $locked->payment_method === 'cash' ? now(ReceiptPrintGuard::OFFICE_TIMEZONE)->toDateString() : null,
                    'receipt_group' => $locked->visit_id ? 'kunjungan-'.$locked->visit_id : null,
                    'proof_path' => $locked->proof_path,
                    'notes' => trim('Setoran kolektif #'.$locked->id.' oleh '.$locked->collector?->name.($locked->notes ? ' — '.$locked->notes : '')),
                ], $actor->id);
            } catch (ValidationException $e) {
                throw new DomainException('Setoran tidak dapat disahkan: '.collect($e->errors())->flatten()->first());
            }

            $locked->update([
                'status' => CollectionReceipt::STATUS_APPROVED,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_note' => $note,
                'payment_id' => $payment->id,
            ]);
            ApprovalDecided::dispatch('collection_receipt', $locked->id, 'approved', $actor->id, $note);

            return $locked;
        });
    }

    public function reject(CollectionReceipt $receipt, User $actor, string $note): CollectionReceipt
    {
        return DB::transaction(function () use ($receipt, $actor, $note) {
            $locked = CollectionReceipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== CollectionReceipt::STATUS_PENDING) {
                throw new DomainException('Setoran ini sudah diproses.');
            }
            $locked->update([
                'status' => CollectionReceipt::STATUS_REJECTED,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ]);
            ApprovalDecided::dispatch('collection_receipt', $locked->id, 'rejected', $actor->id, $note);

            return $locked;
        });
    }
}
