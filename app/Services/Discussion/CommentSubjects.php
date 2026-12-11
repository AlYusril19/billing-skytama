<?php

namespace App\Services\Discussion;

use App\Models\Billing;
use App\Models\CollectionAssignment;
use App\Models\CollectionReceipt;
use App\Models\CollectionVisit;
use App\Models\Payment;
use App\Models\User;
use App\Services\NotificationCenter\NotificationCenter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Objek yang boleh dikomentari dan SIAPA yang boleh melihatnya.
 *
 * Aturan akses komentar = aturan melihat objek: permission halaman objek itu, ditambah
 * "pemilik" yang wajar (petugas kolektif untuk tugas / setoran / kunjungannya sendiri,
 * pencatat pembayaran). Komentar tidak pernah memberi akses lebih dari itu.
 *
 * key (dipakai di URL) => definisi.
 */
class CommentSubjects
{
    public const TYPES = [
        'tagihan' => [
            'model' => Billing::class,
            'module' => 'billing',
            'permissions' => ['billings.view'],
        ],
        'pembayaran' => [
            'model' => Payment::class,
            'module' => 'payments',
            'permissions' => ['payments.view', 'billings.view', 'cashier.report'],
        ],
        'setoran' => [
            'model' => CollectionReceipt::class,
            'module' => 'collection',
            'permissions' => ['collection.view', 'collection.approve-payment'],
        ],
        'penugasan' => [
            'model' => CollectionAssignment::class,
            'module' => 'collection',
            'permissions' => ['collection.view'],
        ],
        'kunjungan' => [
            'model' => CollectionVisit::class,
            'module' => 'collection',
            'permissions' => ['collection.view', 'collection.approve-payment'],
        ],
    ];

    public function __construct(private NotificationCenter $center) {}

    public function keyFor(Model $subject): string
    {
        foreach (self::TYPES as $key => $def) {
            if ($subject instanceof $def['model']) {
                return $key;
            }
        }

        throw new InvalidArgumentException('Objek ini tidak bisa dikomentari: '.$subject::class);
    }

    /** Cari objek dari URL. 404 bila jenis / id tidak dikenal. */
    public function find(string $key, int $id): Model
    {
        $def = self::TYPES[$key] ?? abort(404);

        return $def['model']::query()->findOrFail($id);
    }

    public function module(Model $subject): string
    {
        return self::TYPES[$this->keyFor($subject)]['module'];
    }

    /** User yang memiliki objek ini secara bisnis (di luar permission). */
    public function ownerIds(Model $subject): array
    {
        return array_values(array_filter(match (true) {
            $subject instanceof CollectionReceipt, $subject instanceof CollectionVisit, $subject instanceof CollectionAssignment => [$subject->collector_user_id],
            $subject instanceof Payment => array_merge([$subject->created_by], CollectionReceipt::where('payment_id', $subject->id)->pluck('collector_user_id')->all()),
            // Petugas yang sedang ditugasi tagihan ini.
            // Petugas yang sedang ditugasi tagihan ini; invoice mitra → akun mitranya.
            $subject instanceof Billing => array_merge(CollectionAssignment::query()->whereNull('ended_at')
                ->whereHas('billings', fn ($q) => $q->whereKey($subject->id))->pluck('collector_user_id')->all(),
                [$this->mitraUserId($subject)]),
            default => [],
        }));
    }

    /** Akun mitra pemilik invoice mitra (null bila bukan invoice mitra / belum ditautkan). */
    public function mitraUserId(Model $subject): ?int
    {
        if (! $subject instanceof Billing || ! $subject->isMitraInvoice()) {
            return null;
        }
        $id = $subject->customer?->mitra_user_id;

        return $id ? (int) $id : null;
    }

    /**
     * Staf yang ikut diberi tahu tanpa harus pernah berkomentar: komentar di invoice mitra
     * (pertanyaan / negosiasi dari mitra) → pengelola mitra (mitras.manage).
     *
     * @return Collection<int, int>
     */
    public function watcherIds(Model $subject): Collection
    {
        return $subject instanceof Billing && $subject->isMitraInvoice()
            ? $this->center->usersWithPermission('mitras.manage')
            : collect();
    }

    public function canView(User $user, Model $subject): bool
    {
        // Akun mitra: hanya diskusi invoice mitranya sendiri.
        if ($user->isMitraAccount()) {
            return $user->isActive() && $this->mitraUserId($subject) === $user->id;
        }

        if (! $user->isActive() || ! $user->hasBillingAccess()) {
            return false;
        }

        return $user->canAny(self::TYPES[$this->keyFor($subject)]['permissions'])
            || in_array($user->id, $this->ownerIds($subject), true);
    }

    /**
     * Semua user aktif yang boleh melihat objek (untuk autocomplete & validasi mention).
     *
     * @return Collection<int, int>
     */
    public function viewerIds(Model $subject): Collection
    {
        $ids = collect($this->ownerIds($subject));
        foreach (self::TYPES[$this->keyFor($subject)]['permissions'] as $permission) {
            $ids = $ids->merge($this->center->usersWithPermission($permission));
        }

        return User::query()->whereIn('id', $ids->unique()->all())->active()
            ->pluck('id')->map(fn ($id) => (int) $id)->values();
    }

    /** Judul singkat objek, mis. "Tagihan INV2611…" (dipakai di notifikasi & halaman diskusi). */
    public function label(Model $subject): string
    {
        return match (true) {
            $subject instanceof Billing => 'tagihan '.$subject->invoice_number,
            $subject instanceof Payment => 'pembayaran '.$subject->receiptNumber(),
            $subject instanceof CollectionReceipt => 'setoran kolektif #'.$subject->id,
            $subject instanceof CollectionAssignment => 'penugasan kolektif '.($subject->customer?->name ?? '#'.$subject->id),
            $subject instanceof CollectionVisit => 'kunjungan '.($subject->receipt_number ?: '#'.$subject->id),
            default => 'objek #'.$subject->getKey(),
        };
    }

    /** Nomor referensi untuk pencarian di Notification Center. */
    public function reference(Model $subject): ?string
    {
        return match (true) {
            $subject instanceof Billing => $subject->invoice_number,
            $subject instanceof Payment => $subject->receiptNumber(),
            $subject instanceof CollectionReceipt => $subject->billing?->invoice_number,
            $subject instanceof CollectionAssignment => $subject->customer?->customer_code,
            $subject instanceof CollectionVisit => $subject->receipt_number,
            default => null,
        };
    }

    /**
     * Ringkasan objek untuk kepala halaman diskusi: [label => nilai].
     *
     * @return array<string, string>
     */
    public function summary(Model $subject): array
    {
        $money = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');

        return array_filter(match (true) {
            $subject instanceof Billing => [
                'Pelanggan' => $subject->customer?->name,
                'Invoice' => $subject->invoice_number,
                'Total' => $money($subject->total_amount),
                'Status' => ['unpaid' => 'Belum lunas', 'paid' => 'Lunas', 'cancelled' => 'Dibatalkan'][$subject->status] ?? $subject->status,
            ],
            $subject instanceof Payment => [
                'Kwitansi' => $subject->receiptNumber(),
                'Invoice' => $subject->billing?->invoice_number,
                'Pelanggan' => $subject->billing?->customer?->name,
                'Nominal' => $money($subject->amount),
                'Tanggal' => $subject->payment_date?->format('d/m/Y'),
                'Metode' => $subject->methodLabel(),
            ],
            $subject instanceof CollectionReceipt => [
                'Pelanggan' => $subject->billing?->customer?->name,
                'Invoice' => $subject->billing?->invoice_number,
                'Nominal' => $money($subject->amount),
                'Petugas' => $subject->collector?->name,
                'Status' => CollectionReceipt::STATUSES[$subject->status] ?? $subject->status,
            ],
            $subject instanceof CollectionAssignment => [
                'Pelanggan' => $subject->customer?->name,
                'Desa' => $subject->village_name,
                'Petugas' => $subject->collector?->name,
                'Periode' => $subject->period?->code,
            ],
            $subject instanceof CollectionVisit => [
                'Kwitansi' => $subject->receipt_number,
                'Petugas' => $subject->collector?->name,
                'Waktu' => $subject->visited_at?->format('d/m/Y H:i'),
                'Hasil' => $subject->statusLabel(),
            ],
            default => [],
        }, fn ($v) => filled($v));
    }

    /** Halaman asli objek bagi user ini (null bila tidak ada halaman yang boleh ia buka). */
    public function objectUrl(User $user, Model $subject): ?string
    {
        return match (true) {
            $subject instanceof Billing => $user->isMitraAccount()
                ? route('mitra-portal.billings.show', $subject)
                : ($user->can('billings.view') ? route('billings.show', $subject) : null),
            $subject instanceof Payment => $user->can('billings.view') && $subject->billing_id ? route('billings.show', $subject->billing_id) : null,
            $subject instanceof CollectionReceipt => $user->canAny(['collection.view', 'collection.approve-payment']) ? route('collection.receipts.index') : null,
            $subject instanceof CollectionAssignment => $user->can('collection.view')
                ? route('collection.assignments.show', $subject)
                : ($subject->collector_user_id === $user->id && $subject->ended_at === null ? route('collection.my.show', $subject) : null),
            $subject instanceof CollectionVisit => $user->can('collection.view') && $subject->assignment_id ? route('collection.assignments.show', $subject->assignment_id) : null,
            default => null,
        };
    }

    public function threadUrl(Model $subject, ?int $commentId = null): string
    {
        return route('comments.show', [$this->keyFor($subject), $subject->getKey()]).($commentId ? '#komentar-'.$commentId : '');
    }
}
