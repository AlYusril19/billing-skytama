<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CollectionSyncItem;
use App\Models\Collector;
use App\Models\User;
use App\Services\Collection\OfflineSyncService;
use App\Services\Payment\PaymentService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Sinkronisasi offline penagihan kolektif (PWA petugas) + pemantauan admin.
 *
 * Dipakai DUA kanal dengan aturan yang sama:
 * - API v1 (Bearer token Gudang)      → /api/v1/collection/my/offline/*, /api/v1/collection/sync/*
 * - Web session (PWA /kolektif/app)    → /kolektif/app/api/*  (cookie + CSRF, token Gudang tidak pernah ke perangkat)
 */
class CollectionSyncController extends Controller
{
    public function __construct(private OfflineSyncService $sync) {}

    // ── Petugas ──

    /** Data untuk bekerja offline (unduhan pertama / penyegaran). Khusus petugas aktif. */
    public function snapshot(Request $request): JsonResponse
    {
        $user = $this->user($request);
        abort_unless(Collector::where('user_id', $user->id)->where('is_active', true)->exists(), 403, 'Fitur ini khusus petugas kolektif aktif.');

        return response()->json(['data' => $this->sync->snapshot($user)]);
    }

    /**
     * Kirim satu transaksi offline (multipart bila ada foto). Idempotent per client_uuid:
     * 201 = baru diproses, 200 = kiriman ulang (hasil pertama dikembalikan, tidak diproses lagi).
     * status accepted | conflict; data tidak valid → 422 (tidak disimpan).
     */
    public function store(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate(OfflineSyncService::itemRules(), PaymentService::bankMessages() + [
            'client_uuid.uuid' => 'ID transaksi tidak valid.',
            'reason.required_if' => 'Alasan wajib diisi untuk pilihan ini.',
            'proof.image' => 'Bukti harus berupa foto.',
            'proof.max' => 'Ukuran foto bukti maksimal 4 MB.',
        ]);

        try {
            $out = $this->sync->sync($user, $data, $request->file('proof'), $request->userAgent());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        $label = match (true) {
            $out['result']['duplicate'] => 'Transaksi ini sudah diterima sebelumnya.',
            $out['result']['status'] === CollectionSyncItem::STATUS_ACCEPTED => 'Transaksi tersinkron.',
            default => 'Transaksi masuk daftar pemeriksaan admin.',
        };

        return response()->json(['message' => $label, 'data' => $out['result']], $out['created'] ? 201 : 200);
    }

    /** Status transaksi berdasarkan client_uuid (maks. 200). */
    public function items(Request $request): JsonResponse
    {
        $data = $request->validate([
            'uuids' => ['required', 'array', 'max:200'],
            'uuids.*' => ['uuid'],
        ]);

        return response()->json(['data' => $this->sync->itemStatuses($this->user($request), $data['uuids'])]);
    }

    public function heartbeat(Request $request): JsonResponse
    {
        $data = $request->validate([
            'pending_count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'failed_count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'last_success_at' => ['nullable', 'date'],
            'display_mode' => ['nullable', Rule::in(['app', 'standalone', 'browser'])], // app = APK
            'storage_persisted' => ['nullable', 'boolean'],
            'app_version' => ['nullable', 'string', 'max:30'],
        ]);

        return response()->json(['data' => $this->sync->heartbeat($this->user($request), $data, $request->userAgent())]);
    }

    // ── Admin / Finance ──

    public function status(): JsonResponse
    {
        return response()->json(['data' => $this->sync->statusBoard()]);
    }

    public function conflicts(Request $request): JsonResponse
    {
        $state = $request->query('state', 'open');

        return response()->json(['data' => self::conflictQuery($state, $request->query('user_id'))->limit(200)->get()
            ->map(fn (CollectionSyncItem $i) => self::presentConflict($i))]);
    }

    public function resolve(Request $request, CollectionSyncItem $item): JsonResponse
    {
        $data = $request->validate(self::resolveRules(), self::resolveMessages());

        try {
            $item = $this->sync->resolve($item, $this->user($request), $data['resolution'], $data['resolution_note']);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Konflik ditandai sudah diperiksa.', 'data' => self::presentConflict($item->load('user:id,name', 'resolver:id,name', 'assignment.customer:id,name,customer_code'))]);
    }

    // ── Dipakai juga oleh halaman web admin ──

    public static function conflictQuery(string $state, mixed $userId = null)
    {
        return CollectionSyncItem::with('user:id,name', 'resolver:id,name', 'assignment.customer:id,name,customer_code')
            ->where('status', CollectionSyncItem::STATUS_CONFLICT)
            ->when($state === 'open', fn ($q) => $q->whereNull('resolved_at'))
            ->when($state === 'resolved', fn ($q) => $q->whereNotNull('resolved_at'))
            ->when(ctype_digit((string) $userId), fn ($q) => $q->where('user_id', (int) $userId))
            ->latest('id');
    }

    public static function resolveRules(): array
    {
        return [
            'resolution' => ['required', Rule::in(array_keys(CollectionSyncItem::RESOLUTIONS))],
            'resolution_note' => ['required', 'string', 'max:500'],
        ];
    }

    public static function resolveMessages(): array
    {
        return ['resolution_note.required' => 'Catatan pemeriksaan wajib diisi.'];
    }

    /** @return array<string, mixed> */
    public static function presentConflict(CollectionSyncItem $i): array
    {
        return [
            'id' => $i->id,
            'client_uuid' => $i->client_uuid,
            'collector' => $i->user?->only('id', 'name'),
            'assignment_id' => $i->assignment_id,
            'customer' => $i->assignment?->customer?->only('id', 'customer_code', 'name'),
            'outcome' => $i->outcome,
            'amount' => $i->amount !== null ? (float) $i->amount : null,
            'payload' => $i->payload,
            'has_proof' => filled($i->proof_path),
            'conflict_code' => $i->conflict_code,
            'conflict_label' => $i->conflictLabel(),
            'message' => $i->message,
            'device_recorded_at' => $i->device_recorded_at?->toIso8601String(),
            'received_at' => $i->received_at?->toIso8601String(),
            'resolution' => $i->resolution,
            'resolution_note' => $i->resolution_note,
            'resolved_by' => $i->resolver?->only('id', 'name'),
            'resolved_at' => $i->resolved_at?->toIso8601String(),
        ];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_if($user === null, 403, 'Endpoint ini membutuhkan login user, bukan API key.');

        return $user;
    }
}
