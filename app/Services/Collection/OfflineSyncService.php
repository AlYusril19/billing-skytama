<?php

namespace App\Services\Collection;

use App\Events\NotificationCenter\ApprovalDecided;
use App\Events\NotificationCenter\ApprovalRequested;
use App\Http\Controllers\Collection\MyCollectionController;
use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\CollectionAssignment;
use App\Models\CollectionReceipt;
use App\Models\CollectionSyncItem;
use App\Models\CollectionSyncState;
use App\Models\CollectionVisit;
use App\Models\Collector;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\PublicCatalog\PublicCatalogService;
use App\Support\Banks;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Offline-first penagihan kolektif (PWA petugas).
 *
 * - snapshot(): data yang diunduh perangkat untuk bekerja tanpa internet.
 * - sync(): satu transaksi perangkat → kunjungan / setoran pending lewat FieldService
 *   (mekanisme existing). Idempotent: client_uuid yang sama tidak pernah diproses dua kali,
 *   kirim ulang mengembalikan hasil pertama. Billing TIDAK pernah berubah di sini: tetap
 *   setoran pending → pengesahan admin/operator → PaymentService::record().
 * - Server tidak memercayai angka perangkat: penugasan, status petugas, izin & sisa tagihan
 *   dihitung ulang. Bila tidak cocok → item berstatus conflict (tidak membuat kunjungan /
 *   setoran apa pun, tidak menimpa data) dan masuk daftar pemeriksaan admin/finance.
 * - Waktu perangkat (device_recorded_at) & waktu diterima server dicatat; semua dicatat di audit.
 */
class OfflineSyncService
{
    /** Toleransi jam perangkat yang lebih cepat dari server. */
    public const CLOCK_SKEW_MINUTES = 10;

    /** Transaksi offline lebih lama dari ini ditolak (perangkat terlalu lama tidak sinkron). */
    public const MAX_AGE_DAYS = 62;

    public function __construct(
        private FieldService $field,
        private CollectionPerformanceService $performance,
        private AuditLogger $audit,
    ) {}

    /** Aturan validasi satu transaksi dari perangkat (web & API). */
    public static function itemRules(): array
    {
        return [
            'client_uuid' => ['required', 'uuid'],
            'assignment_id' => ['required', 'integer'],
            'recorded_at' => ['required', 'date'],
            'app_version' => ['nullable', 'string', 'max:30'],
            // Nomor kwitansi yang dicetak APK saat offline (KS<user>-<yymmdd>-<acak>).
            'client_receipt_code' => ['nullable', 'string', 'max:40', 'regex:/^KS[0-9]+-[0-9]{6}-[0-9A-Z]{4,8}$/'],
            // Geotag dari HP saat mencatat (opsional: GPS bisa mati / izin ditolak).
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'location_accuracy' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'location_at' => ['nullable', 'date'],
        ] + array_diff_key(MyCollectionController::reportRules(), [
            // Tanggal dicek terhadap tanggal pencatatan di perangkat (lihat checkDates()).
            'received_at' => 1, 'promised_date' => 1,
        ]) + [
            'received_at' => ['required_if:outcome,paid', 'nullable', 'date'],
            'promised_date' => ['nullable', 'date'],
        ];
    }

    // ── Unduhan untuk perangkat ──

    /** @return array<string, mixed> */
    public function snapshot(User $user): array
    {
        $assignments = $this->performance->query()
            ->with(['visits' => fn ($q) => $q->latest('visited_at')])
            ->where('collector_user_id', $user->id)->whereNull('ended_at')
            ->get();

        // Setoran pending SEMUA petugas per billing (sisa yang bisa disetor), satu query.
        $billingIds = $assignments->flatMap(fn ($a) => $a->billings->pluck('id'))->unique()->values();
        $pending = CollectionReceipt::whereIn('billing_id', $billingIds)->where('status', CollectionReceipt::STATUS_PENDING)
            ->selectRaw('billing_id, SUM(amount) as total')->groupBy('billing_id')->pluck('total', 'billing_id');
        $receiptNumbers = CollectionVisit::whereIn('id', $assignments->flatMap(fn ($a) => $a->receipts->pluck('visit_id'))->filter()->unique())
            ->pluck('receipt_number', 'id');

        $tasks = $assignments->map(function (CollectionAssignment $a) use ($pending, $receiptNumbers) {
            $billings = $a->billings->sortBy([['period_start', 'asc'], ['id', 'asc']])->values()->map(function (Billing $b) use ($pending) {
                $outstanding = $b->outstandingAmount();

                return [
                    'id' => $b->id,
                    'invoice_number' => $b->invoice_number,
                    'service_number' => $b->service_number,
                    'period_start' => $b->period_start?->toDateString(),
                    'period_end' => $b->period_end?->toDateString(),
                    'due_date' => $b->due_date?->toDateString(),
                    'status' => $b->status,
                    'total_amount' => (float) $b->total_amount,
                    'outstanding_snapshot' => (float) $b->pivot->outstanding_snapshot,
                    'outstanding' => $outstanding,
                    'available' => $b->status === Billing::STATUS_UNPAID ? max(0, round($outstanding - (float) ($pending[$b->id] ?? 0), 2)) : 0.0,
                ];
            });

            return [
                'id' => $a->id,
                'billing_period' => $a->period?->only('id', 'code'),
                'customer' => $a->customer?->only('id', 'customer_code', 'name', 'alias', 'phone', 'village', 'address', 'google_maps_url'),
                'village' => $a->village_name,
                'source' => $a->source,
                'visit_status' => $a->last_visit_status,
                'visit_status_label' => $a->visitLabel(),
                'last_visit_at' => $a->last_visit_at?->toIso8601String(),
                'available' => round($billings->sum('available'), 2),
                'billings' => $billings,
                'receipts' => $a->receipts->sortByDesc('id')->values()->map(fn (CollectionReceipt $r) => [
                    'id' => $r->id, 'billing_id' => $r->billing_id, 'amount' => (float) $r->amount,
                    'received_at' => $r->received_at?->toDateString(), 'payment_method' => $r->payment_method,
                    'status' => $r->status, 'review_note' => $r->review_note, 'visit_id' => $r->visit_id,
                    'receipt_number' => $r->visit_id ? ($receiptNumbers[$r->visit_id] ?? null) : null,
                ]),
                'visits' => $a->visits->take(5)->values()->map(fn (CollectionVisit $v) => [
                    'id' => $v->id, 'status' => $v->status, 'status_label' => $v->statusLabel(),
                    'visited_at' => $v->visited_at?->toIso8601String(), 'reason' => $v->reason,
                    'promised_date' => $v->promised_date?->toDateString(), 'notes' => $v->notes, 'channel' => $v->channel,
                ]),
            ] + $this->performance->assignmentStats($a);
        })->sortBy([fn ($x, $y) => strnatcasecmp((string) $x['village'], (string) $y['village']), fn ($x, $y) => strcmp($x['customer']['name'] ?? '', $y['customer']['name'] ?? '')])
            ->values();

        $period = BillingPeriod::whereIn('id', $assignments->pluck('billing_period_id')->unique())->orderByDesc('start_date')->first();
        $now = now();
        CollectionSyncState::updateOrCreate(['user_id' => $user->id], ['last_snapshot_at' => $now]);

        return [
            'server_time' => $now->toIso8601String(),
            'user' => ['id' => $user->id, 'name' => $user->name],
            'permissions' => [
                'receive_payment' => $user->can('collection.receive-payment'),
                'visit' => $user->can('collection.visit'),
            ],
            'period' => $period?->only('id', 'code'),
            'summary' => $period ? $this->performance->collectorSummary($user->id, $period) : null,
            'tasks' => $tasks,
            'conflicts' => CollectionSyncItem::with('visit:id,receipt_number')->where('user_id', $user->id)
                ->where('status', CollectionSyncItem::STATUS_CONFLICT)->latest('id')->limit(100)->get()
                ->map(fn (CollectionSyncItem $i) => $i->toDeviceResult()),
            // Untuk kwitansi cetak APK & batas kerja offline.
            'company' => array_intersect_key(app(PublicCatalogService::class)->company(), array_flip(['name', 'address', 'phone', 'whatsapp'])),
            'offline_max_hours' => (int) config('services.collection.offline_max_hours', 24),
            // Desain struk 58mm dari web admin (dipakai juga saat mencetak offline).
            'receipt_design' => app(\App\Services\Receipts\ReceiptDesignService::class)->forDevice(),
            // Lokasi berkala saat bertugas (APK).
            'location_interval_minutes' => (int) config('services.collection.location_interval_minutes', 10),
            'duty' => app(LocationService::class)->openSession($user)?->only('client_uuid', 'started_at'),
            'options' => [
                'methods' => CollectionReceipt::METHODS,
                'not_paid_statuses' => CollectionVisit::NOT_PAID_STATUSES,
                'reason_required' => CollectionVisit::REASON_REQUIRED,
                'banks' => Banks::options(),
                'bank_other' => Banks::OTHER,
            ],
        ];
    }

    // ── Sinkronisasi satu transaksi ──

    /**
     * @param  array<string, mixed>  $data  sudah lolos itemRules()
     * @return array{result: array<string, mixed>, created: bool}
     */
    public function sync(User $user, array $data, ?UploadedFile $proof = null, ?string $userAgent = null): array
    {
        $uuid = strtolower((string) $data['client_uuid']);

        if ($existing = $this->findItem($uuid)) {
            return $this->duplicate($existing, $user);
        }

        $received = now();
        // Offset dari HP dipertahankan untuk menentukan TANGGAL pencatatan menurut HP (mis. WIB),
        // lalu disimpan dalam zona waktu aplikasi.
        $recordedLocal = CarbonImmutable::parse($data['recorded_at']);
        $recorded = $recordedLocal->setTimezone(config('app.timezone'));
        $this->checkDates($data, $recorded, $received, $recordedLocal->toDateString());

        // Perangkat yang jamnya lebih cepat: waktu kunjungan tidak boleh di masa depan.
        $visitedAt = $recorded->greaterThan($received) ? $received : $recorded;
        $meta = [
            'client_uuid' => $uuid,
            'device_recorded_at' => $recorded,
            'server_received_at' => $received,
            'channel' => 'offline',
            'visited_at' => $visitedAt,
        ];
        if (filled($data['latitude'] ?? null) && filled($data['longitude'] ?? null)) {
            $meta += [
                'latitude' => round((float) $data['latitude'], 7),
                'longitude' => round((float) $data['longitude'], 7),
                'location_accuracy' => isset($data['location_accuracy']) ? (int) $data['location_accuracy'] : null,
                'location_at' => filled($data['location_at'] ?? null) ? CarbonImmutable::parse($data['location_at'])->setTimezone(config('app.timezone')) : $recorded,
            ];
        }
        if (($data['outcome'] ?? null) === 'paid' && filled($data['client_receipt_code'] ?? null)) {
            $code = strtoupper((string) $data['client_receipt_code']);
            if (! str_starts_with($code, 'KS'.$user->id.'-')) {
                throw ValidationException::withMessages(['client_receipt_code' => 'Nomor kwitansi lapangan tidak sesuai petugas.']);
            }
            if (CollectionVisit::where('client_receipt_code', $code)->exists()) {
                throw ValidationException::withMessages(['client_receipt_code' => 'Nomor kwitansi lapangan sudah dipakai.']);
            }
            $meta['client_receipt_code'] = $code;
        }
        $payload = array_intersect_key($data, array_flip([
            'assignment_id', 'outcome', 'amount', 'received_at', 'payment_method', 'status', 'reason', 'promised_date', 'notes',
            'sender_bank', 'sender_bank_name', 'sender_account_number', 'sender_account_name', 'destination_account_id', 'client_receipt_code',
            'latitude', 'longitude', 'location_accuracy', 'location_at',
        ]));

        try {
            $item = DB::transaction(function () use ($user, $data, $proof, $meta, $payload, $uuid, $recorded, $received) {
                $assignment = CollectionAssignment::whereKey($data['assignment_id'])->lockForUpdate()->first();
                [$code, $message] = $this->detectConflict($user, $assignment, $data);

                $visit = null;
                if ($code === null) {
                    try {
                        $visit = $this->field->report($assignment, $user, $this->withAutoReason($assignment, $data), $proof, $meta);
                    } catch (ValidationException $e) {
                        // Kalah balapan dengan setoran lain atau aturan server berbeda: jangan tolak diam-diam.
                        $code = isset($e->errors()['amount']) ? 'amount_exceeds_outstanding' : 'invalid';
                        $message = collect($e->errors())->flatten()->first();
                    } catch (DomainException|AuthorizationException $e) {
                        $code = 'assignment_ended';
                        $message = $e->getMessage();
                    }
                }

                $item = CollectionSyncItem::create([
                    'client_uuid' => $uuid,
                    'user_id' => $user->id,
                    'assignment_id' => $assignment?->id,
                    'outcome' => $data['outcome'],
                    'amount' => $data['outcome'] === 'paid' ? round((float) $data['amount'], 2) : null,
                    'payload' => $payload,
                    'proof_path' => $code !== null && $proof ? $this->storeConflictProof($proof) : null,
                    'device_recorded_at' => $recorded,
                    'received_at' => $received,
                    'status' => $code === null ? CollectionSyncItem::STATUS_ACCEPTED : CollectionSyncItem::STATUS_CONFLICT,
                    'conflict_code' => $code,
                    'message' => $message ? Str::limit($message, 490) : null,
                    'visit_id' => $visit?->id,
                    'app_version' => $data['app_version'] ?? null,
                ]);
                if ($item->status === CollectionSyncItem::STATUS_CONFLICT) {
                    ApprovalRequested::dispatch('sync_conflict', $item->id, $user->id);
                }

                return $item;
            });
        } catch (UniqueConstraintViolationException) {
            // Dua kiriman bersamaan dengan UUID sama: yang kalah mengembalikan hasil yang menang.
            $existing = $this->findItem($uuid);
            if (! $existing) {
                throw new DomainException('Transaksi sedang diproses. Coba sinkron lagi.');
            }

            return $this->duplicate($existing, $user);
        }

        $item->load('visit:id,receipt_number');
        $this->audit->record(
            $item->status === CollectionSyncItem::STATUS_ACCEPTED ? 'collection.sync_accepted' : 'collection.sync_conflict',
            'collection', $item, null,
            ['client_uuid' => $uuid, 'status' => $item->status, 'conflict_code' => $item->conflict_code, 'outcome' => $item->outcome, 'amount' => $item->amount, 'visit_id' => $item->visit_id],
            $item->status === CollectionSyncItem::STATUS_ACCEPTED
                ? 'Sinkronisasi offline diterima ('.$user->name.')'
                : 'Sinkronisasi offline masuk pemeriksaan: '.$item->conflictLabel().' ('.$user->name.')',
            ['device_recorded_at' => $recorded->toIso8601String(), 'server_received_at' => $received->toIso8601String(), 'assignment_id' => $item->assignment_id],
            $user,
        );
        $this->touchState($user, ['last_sync_at' => $received, 'app_version' => $data['app_version'] ?? null, 'user_agent' => $userAgent]);

        return ['result' => $item->toDeviceResult(), 'created' => true];
    }

    /**
     * Status transaksi milik user (untuk perangkat yang putus di tengah pengiriman / memantau
     * hasil pemeriksaan konflik). UUID yang belum pernah diterima → "unknown".
     *
     * @param  list<string>  $uuids
     * @return array<string, array<string, mixed>>
     */
    public function itemStatuses(User $user, array $uuids): array
    {
        $uuids = array_values(array_unique(array_map('strtolower', $uuids)));
        $found = CollectionSyncItem::with('visit:id,receipt_number')->where('user_id', $user->id)->whereIn('client_uuid', $uuids)->get()->keyBy('client_uuid');

        return collect($uuids)->mapWithKeys(fn ($u) => [$u => $found->has($u) ? $found[$u]->toDeviceResult() : ['client_uuid' => $u, 'status' => 'unknown']])->all();
    }

    /** Laporan kondisi perangkat (jumlah antrean, sukses terakhir) untuk dipantau admin. */
    public function heartbeat(User $user, array $data, ?string $userAgent = null): array
    {
        $lastSuccess = filled($data['last_success_at'] ?? null) ? CarbonImmutable::parse($data['last_success_at']) : null;
        if ($lastSuccess && $lastSuccess->greaterThan(now())) {
            $lastSuccess = CarbonImmutable::now();
        }
        $state = $this->touchState($user, array_filter([
            'last_heartbeat_at' => now(),
            'pending_count' => (int) ($data['pending_count'] ?? 0),
            'failed_count' => (int) ($data['failed_count'] ?? 0),
            'display_mode' => $data['display_mode'] ?? null,
            'storage_persisted' => isset($data['storage_persisted']) ? (bool) $data['storage_persisted'] : null,
            'last_success_at' => $lastSuccess,
            'app_version' => $data['app_version'] ?? null,
            'user_agent' => $userAgent,
        ], fn ($v) => $v !== null));

        return [
            'server_time' => now()->toIso8601String(),
            'open_conflicts' => CollectionSyncItem::openConflicts()->where('user_id', $user->id)->count(),
            'last_sync_at' => $state->last_sync_at?->toIso8601String(),
        ];
    }

    // ── Admin / Finance ──

    /** Status sinkronisasi semua petugas (aktif & nonaktif yang masih punya konflik). */
    public function statusBoard(): Collection
    {
        $states = CollectionSyncState::all()->keyBy('user_id');
        $conflicts = CollectionSyncItem::openConflicts()->selectRaw('user_id, COUNT(*) as n')->groupBy('user_id')->pluck('n', 'user_id');
        $today = CollectionSyncItem::where('status', CollectionSyncItem::STATUS_ACCEPTED)->where('received_at', '>=', today())
            ->selectRaw('user_id, COUNT(*) as n')->groupBy('user_id')->pluck('n', 'user_id');

        return Collector::with('user:id,name', 'team:id,name')->get()
            ->filter(fn (Collector $c) => $c->is_active || ($conflicts[$c->user_id] ?? 0) > 0 || $states->has($c->user_id))
            ->map(function (Collector $c) use ($states, $conflicts, $today) {
                $s = $states->get($c->user_id);

                return [
                    'user_id' => $c->user_id,
                    'name' => $c->user?->name ?? '-',
                    'team' => $c->team?->name,
                    'is_active' => $c->is_active,
                    'last_snapshot_at' => $s?->last_snapshot_at,
                    'last_sync_at' => $s?->last_sync_at,
                    'last_success_at' => $s?->last_success_at,
                    'last_heartbeat_at' => $s?->last_heartbeat_at,
                    'pending_count' => (int) ($s?->pending_count ?? 0),
                    'failed_count' => (int) ($s?->failed_count ?? 0),
                    'display_mode' => $s?->display_mode,
                    'storage_persisted' => $s?->storage_persisted,
                    // Tab browser tanpa penyimpanan permanen (mis. mode Penyamaran): data bisa hilang.
                    'storage_unsafe' => $s !== null && $s->display_mode === 'browser' && $s->storage_persisted === false,
                    'open_conflicts' => (int) ($conflicts[$c->user_id] ?? 0),
                    'accepted_today' => (int) ($today[$c->user_id] ?? 0),
                    'app_version' => $s?->app_version,
                ];
            })->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /** Tandai konflik sudah diperiksa. Tidak membuat kunjungan / setoran / pembayaran. */
    public function resolve(CollectionSyncItem $item, User $actor, string $resolution, string $note): CollectionSyncItem
    {
        if (! array_key_exists($resolution, CollectionSyncItem::RESOLUTIONS)) {
            throw new DomainException('Pilihan penyelesaian tidak dikenal.');
        }

        return DB::transaction(function () use ($item, $actor, $resolution, $note) {
            $locked = CollectionSyncItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== CollectionSyncItem::STATUS_CONFLICT) {
                throw new DomainException('Transaksi ini tidak perlu pemeriksaan.');
            }
            if ($locked->resolved_at !== null) {
                throw new DomainException('Konflik ini sudah diperiksa.');
            }
            $locked->update(['resolution' => $resolution, 'resolution_note' => $note, 'resolved_by' => $actor->id, 'resolved_at' => now()]);
            $this->audit->record('collection.sync_conflict_resolved', 'collection', $locked,
                ['resolved_at' => null],
                ['resolution' => $resolution, 'resolution_note' => $note],
                'Konflik sinkronisasi #'.$locked->id.' diperiksa: '.CollectionSyncItem::RESOLUTIONS[$resolution]);
            ApprovalDecided::dispatch('sync_conflict', $locked->id, 'resolved', $actor->id, CollectionSyncItem::RESOLUTIONS[$resolution].' — '.$note);

            return $locked;
        });
    }

    // ── internal ──

    private function findItem(string $uuid): ?CollectionSyncItem
    {
        return CollectionSyncItem::with('visit:id,receipt_number')->where('client_uuid', $uuid)->first();
    }

    /** @return array{result: array<string, mixed>, created: bool} */
    private function duplicate(CollectionSyncItem $existing, User $user): array
    {
        if ($existing->user_id !== $user->id) {
            // UUID acak tidak mungkin bentrok antarpetugas; tolak tanpa membuka data petugas lain.
            throw ValidationException::withMessages(['client_uuid' => 'ID transaksi sudah dipakai. Buat ulang transaksi ini.']);
        }
        $this->audit->record('collection.sync_duplicate', 'collection', $existing, null, ['client_uuid' => $existing->client_uuid],
            'Kiriman ulang transaksi offline diabaikan (sudah diterima)', [], $user);

        return ['result' => $existing->toDeviceResult(true), 'created' => false];
    }

    /**
     * Tanggal dinilai terhadap tanggal pencatatan di perangkat, bukan tanggal server,
     * agar transaksi kemarin yang baru tersinkron hari ini tetap sah.
     */
    private function checkDates(array $data, CarbonImmutable $recorded, $received, string $day): void
    {
        if ($recorded->lessThan($received->copy()->subDays(self::MAX_AGE_DAYS))) {
            throw ValidationException::withMessages(['recorded_at' => 'Transaksi terlalu lama (lebih dari '.self::MAX_AGE_DAYS.' hari). Laporkan ke admin.']);
        }
        if ($recorded->greaterThan($received->copy()->addMinutes(self::CLOCK_SKEW_MINUTES))) {
            throw ValidationException::withMessages(['recorded_at' => 'Jam perangkat lebih cepat dari server. Perbaiki tanggal & jam HP lalu sinkron ulang.']);
        }
        if (($data['outcome'] ?? null) === 'paid' && filled($data['received_at'] ?? null) && CarbonImmutable::parse($data['received_at'])->toDateString() > $day) {
            throw ValidationException::withMessages(['received_at' => 'Tanggal terima tidak boleh setelah tanggal pencatatan.']);
        }
        if (filled($data['promised_date'] ?? null) && CarbonImmutable::parse($data['promised_date'])->toDateString() < $day) {
            throw ValidationException::withMessages(['promised_date' => 'Tanggal janji bayar tidak boleh sebelum tanggal kunjungan.']);
        }
    }

    /** @return array{0: ?string, 1: ?string} [kode konflik, pesan] */
    private function detectConflict(User $user, ?CollectionAssignment $assignment, array $data): array
    {
        if (! Collector::where('user_id', $user->id)->where('is_active', true)->exists()) {
            return ['collector_inactive', 'Akun petugas sudah dinonaktifkan saat transaksi ini dikirim.'];
        }
        if ($assignment === null) {
            return ['assignment_missing', 'Penugasan #'.$data['assignment_id'].' tidak ditemukan.'];
        }
        if ($assignment->collector_user_id !== $user->id) {
            return ['assignment_moved', 'Pelanggan ini sudah tidak ditugaskan ke Anda.'];
        }
        if (! $assignment->isActive() && in_array($assignment->end_reason, ['reassigned', 'village_pic_changed'], true)) {
            return ['assignment_moved', 'Pelanggan ini sudah dipindahkan ke petugas lain ('.CollectionAssignment::END_REASONS[$assignment->end_reason].').'];
        }
        if (! $assignment->isActive()) {
            return ['assignment_ended', 'Penugasan sudah ditutup ('.(CollectionAssignment::END_REASONS[$assignment->end_reason] ?? $assignment->end_reason).').'];
        }
        $paid = $data['outcome'] === 'paid';
        if (! $user->can($paid ? 'collection.receive-payment' : 'collection.visit')) {
            return ['not_permitted', 'Izin '.($paid ? 'menerima setoran' : 'mencatat kunjungan').' sudah dicabut.'];
        }
        if (! $paid) {
            return [null, null];
        }

        $available = round($this->field->availableFor($assignment)->sum(), 2);
        if ($available <= 0) {
            return ['billing_settled', 'Tagihan pelanggan sudah lunas, dibatalkan, atau seluruh sisanya sudah disetor petugas.'];
        }
        if (round((float) $data['amount'], 2) > $available) {
            return ['amount_exceeds_outstanding', 'Nominal Rp'.number_format((float) $data['amount'], 0, ',', '.').' melebihi sisa tagihan terbaru Rp'.number_format($available, 0, ',', '.').'.'];
        }

        return [null, null];
    }

    /**
     * Perangkat menganggap lunas (alasan kosong) tetapi sisa di server lebih besar
     * (mis. pembayaran lain dibatalkan): tetap diterima sebagai bayar sebagian dengan
     * alasan otomatis, bukan ditolak.
     */
    private function withAutoReason(CollectionAssignment $assignment, array $data): array
    {
        if ($data['outcome'] === 'paid' && blank($data['reason'] ?? null)) {
            $data['reason'] = 'Dicatat offline sebagai lunas; sisa tagihan di server lebih besar dari data perangkat.';
        }

        return $data;
    }

    private function storeConflictProof(UploadedFile $proof): string
    {
        return $proof->storeAs('collection-sync/'.now()->format('Y/m'), Str::random(32).'.'.$proof->guessExtension(), FieldService::PROOF_DISK);
    }

    private function touchState(User $user, array $values): CollectionSyncState
    {
        return CollectionSyncState::updateOrCreate(['user_id' => $user->id], array_filter($values, fn ($v) => $v !== null));
    }
}
