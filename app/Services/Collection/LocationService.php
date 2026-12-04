<?php

namespace App\Services\Collection;

use App\Models\CollectionDutySession;
use App\Models\CollectionLocation;
use App\Models\CollectionVisit;
use App\Models\Collector;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lokasi petugas kolektif (APK).
 *
 * Prinsip (UU PDP 27/2022 — data lokasi = data pribadi):
 * - Lokasi berkala HANYA dicatat di dalam sesi bertugas yang dimulai & diakhiri petugas sendiri;
 *   HP menampilkan notifikasi "Lokasi dibagikan" selama sesi berjalan.
 * - Geotag kunjungan/setoran disimpan bersama transaksinya sebagai bukti hadir.
 * - Titik berkala dihapus otomatis setelah masa simpan (bawaan 90 hari).
 * - Hanya pemegang `collection.location` yang bisa melihat; setiap tampilan diaudit.
 * - Semua unggahan idempotent per client_uuid (HP boleh kirim ulang saat sinyal putus).
 */
class LocationService
{
    /** Batas wajar titik per unggahan & selisih jam HP. */
    public const MAX_POINTS = 500;

    public function __construct(private AuditLogger $audit) {}

    public function openSession(User $user): ?CollectionDutySession
    {
        return CollectionDutySession::where('user_id', $user->id)->whereNull('ended_at')->latest('started_at')->first();
    }

    /** Mulai bertugas. Sesi lama yang masih terbuka ditutup otomatis. Idempotent per client_uuid. */
    public function startDuty(User $user, string $clientUuid, CarbonInterface $startedAt): CollectionDutySession
    {
        $this->ensureCollector($user);
        $clientUuid = strtolower($clientUuid);

        return DB::transaction(function () use ($user, $clientUuid, $startedAt) {
            $existing = CollectionDutySession::where('client_uuid', $clientUuid)->first();
            if ($existing) {
                $this->ensureOwner($existing, $user);

                return $existing;
            }

            CollectionDutySession::where('user_id', $user->id)->whereNull('ended_at')->lockForUpdate()->get()
                ->each(fn (CollectionDutySession $s) => $s->update(['ended_at' => min($startedAt, now()), 'end_reason' => 'auto']));

            $session = CollectionDutySession::create([
                'client_uuid' => $clientUuid,
                'user_id' => $user->id,
                'started_at' => $this->clamp($startedAt),
            ]);
            $this->audit->record('collection.duty_started', 'collection', $session, null,
                ['started_at' => $session->started_at->toIso8601String()], 'Mulai bertugas (lokasi dibagikan): '.$user->name, [], $user);

            return $session;
        });
    }

    public function endDuty(User $user, string $clientUuid, CarbonInterface $endedAt, string $reason = 'manual'): CollectionDutySession
    {
        $session = CollectionDutySession::where('client_uuid', strtolower($clientUuid))->first();
        if (! $session) {
            throw ValidationException::withMessages(['client_uuid' => 'Sesi bertugas tidak ditemukan.']);
        }
        $this->ensureOwner($session, $user);

        if ($session->isOpen()) {
            $session->update(['ended_at' => max($session->started_at, $this->clamp($endedAt)), 'end_reason' => $reason]);
            $this->audit->record('collection.duty_ended', 'collection', $session, null,
                ['ended_at' => $session->ended_at->toIso8601String(), 'reason' => $reason], 'Selesai bertugas: '.$user->name, [], $user);
        }

        return $session;
    }

    /**
     * Simpan titik lokasi berkala. Titik di luar sesi bertugas milik user ditolak diam-diam
     * (tidak disimpan) agar tidak ada pelacakan di luar jam tugas.
     *
     * @param  list<array{client_uuid: string, latitude: float, longitude: float, accuracy?: ?int, recorded_at: string, session_uuid: string}>  $points
     * @return array{stored: int, duplicate: int, rejected: int}
     */
    public function storePoints(User $user, array $points): array
    {
        $this->ensureCollector($user, allowInactive: true);
        $sessions = CollectionDutySession::where('user_id', $user->id)
            ->whereIn('client_uuid', collect($points)->pluck('session_uuid')->map(fn ($u) => strtolower((string) $u))->unique())
            ->get()->keyBy('client_uuid');

        $rows = [];
        $rejected = 0;
        $now = now();
        foreach ($points as $p) {
            $session = $sessions->get(strtolower((string) $p['session_uuid']));
            $at = CarbonImmutable::parse($p['recorded_at'])->setTimezone(config('app.timezone'));
            $inside = $session
                && $at->greaterThanOrEqualTo($session->started_at->copy()->subMinutes(2))
                && ($session->ended_at === null || $at->lessThanOrEqualTo($session->ended_at->copy()->addMinutes(2)))
                && $at->lessThanOrEqualTo($now->copy()->addMinutes(10));
            if (! $inside) {
                $rejected++;

                continue;
            }
            $rows[] = [
                'client_uuid' => strtolower((string) $p['client_uuid']),
                'user_id' => $user->id,
                'duty_session_id' => $session->id,
                'latitude' => round((float) $p['latitude'], 7),
                'longitude' => round((float) $p['longitude'], 7),
                'accuracy' => isset($p['accuracy']) ? (int) $p['accuracy'] : null,
                'recorded_at' => $at,
                'received_at' => $now,
            ];
        }

        $stored = $rows ? CollectionLocation::insertOrIgnore($rows) : 0;

        return ['stored' => $stored, 'duplicate' => count($rows) - $stored, 'rejected' => $rejected];
    }

    /**
     * Data Peta Petugas pada satu tanggal: posisi terakhir tiap petugas, jejak lokasi bertugas,
     * dan geotag kunjungan. Setiap tampilan dicatat di audit (siapa melihat lokasi siapa).
     *
     * @return array{date: string, collectors: Collection}
     */
    public function map(CarbonInterface $date, ?int $userId, User $viewer, bool $audit = true): array
    {
        $from = $date->copy()->startOfDay();
        $to = $date->copy()->endOfDay();

        $collectors = Collector::with('user:id,name', 'team:id,name')
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->get()->sortBy(fn ($c) => $c->user?->name, SORT_NATURAL | SORT_FLAG_CASE);

        $points = CollectionLocation::whereIn('user_id', $collectors->pluck('user_id'))
            ->whereBetween('recorded_at', [$from, $to])->orderBy('recorded_at')
            ->get(['user_id', 'latitude', 'longitude', 'accuracy', 'recorded_at'])->groupBy('user_id');

        $visits = CollectionVisit::with('assignment.customer:id,name,customer_code')
            ->whereIn('collector_user_id', $collectors->pluck('user_id'))
            ->whereBetween('visited_at', [$from, $to])->whereNotNull('latitude')->orderBy('visited_at')
            ->get()->groupBy('collector_user_id');

        $open = CollectionDutySession::whereIn('user_id', $collectors->pluck('user_id'))->whereNull('ended_at')->get()->keyBy('user_id');
        $sessions = CollectionDutySession::whereIn('user_id', $collectors->pluck('user_id'))
            ->where('started_at', '<=', $to)->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $from))
            ->orderBy('started_at')->get()->groupBy('user_id');

        $rows = $collectors->map(function (Collector $c) use ($points, $visits, $open, $sessions) {
            $trail = ($points[$c->user_id] ?? collect())->map(fn ($p) => [
                'lat' => $p->latitude, 'lng' => $p->longitude, 'acc' => $p->accuracy, 'at' => $p->recorded_at->toIso8601String(),
            ])->values();
            $geo = ($visits[$c->user_id] ?? collect())->map(fn (CollectionVisit $v) => [
                'lat' => $v->latitude, 'lng' => $v->longitude, 'acc' => $v->location_accuracy,
                'at' => ($v->location_at ?? $v->visited_at)->toIso8601String(),
                'status' => $v->statusLabel(), 'receipt' => $v->receipt_number,
                'customer' => $v->assignment?->customer ? $v->assignment->customer->name.' ('.$v->assignment->customer->customer_code.')' : null,
            ])->values();
            $last = collect([$trail->last(), $geo->last()])->filter()->sortBy('at')->last();

            return [
                'user_id' => $c->user_id,
                'name' => $c->user?->name ?? '-',
                'team' => $c->team?->name,
                'active' => $c->is_active,
                'on_duty' => $open->has($c->user_id),
                'duty_since' => $open->get($c->user_id)?->started_at?->toIso8601String(),
                'sessions' => ($sessions[$c->user_id] ?? collect())->map(fn ($s) => [
                    'started_at' => $s->started_at->toIso8601String(), 'ended_at' => $s->ended_at?->toIso8601String(),
                ])->values(),
                'last' => $last,
                'trail' => $trail,
                'visits' => $geo,
            ];
        })->filter(fn ($r) => $r['active'] || $r['last'])->values();

        $audit && $this->audit->record('collection.location_viewed', 'collection', null, null,
            ['date' => $date->toDateString(), 'collector_user_id' => $userId, 'collectors' => $rows->count()],
            'Melihat Peta Petugas '.$date->toDateString(), [], $viewer);

        return ['date' => $date->toDateString(), 'collectors' => $rows];
    }

    /** Hapus titik lokasi berkala yang melewati masa simpan. Geotag kunjungan tidak disentuh. */
    public function purge(?int $days = null): int
    {
        $days ??= (int) config('services.collection.location_retention_days', 90);
        $cutoff = now()->subDays(max(1, $days));
        $deleted = CollectionLocation::where('recorded_at', '<', $cutoff)->delete();
        CollectionDutySession::whereNotNull('ended_at')->where('ended_at', '<', $cutoff)->delete();

        return $deleted;
    }

    // ── internal ──

    private function ensureCollector(User $user, bool $allowInactive = false): void
    {
        $collector = Collector::where('user_id', $user->id)->first();
        abort_if(! $collector || (! $allowInactive && ! $collector->is_active), 403, 'Fitur ini khusus petugas kolektif aktif.');
    }

    private function ensureOwner(CollectionDutySession $session, User $user): void
    {
        if ($session->user_id !== $user->id) {
            throw ValidationException::withMessages(['client_uuid' => 'ID sesi sudah dipakai. Mulai ulang sesi bertugas.']);
        }
    }

    /** Waktu HP yang lebih cepat dari server dipotong ke waktu server. */
    private function clamp(CarbonInterface $at): CarbonInterface
    {
        $at = CarbonImmutable::instance($at)->setTimezone(config('app.timezone'));

        return $at->greaterThan(now()) ? CarbonImmutable::now() : $at;
    }
}
