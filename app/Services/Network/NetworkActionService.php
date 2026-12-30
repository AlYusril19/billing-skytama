<?php

namespace App\Services\Network;

use App\Events\NotificationCenter\ActivityOccurred;
use App\Events\NotificationCenter\ApprovalDecided;
use App\Events\NotificationCenter\ApprovalRequested;
use App\Jobs\ExecuteNetworkAction;
use App\Models\CustomerService;
use App\Models\NetworkAction;
use App\Models\NetworkActionLog;
use App\Models\NetworkRouter;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Network\RouterOs\RouterOsConnectionException;
use App\Services\Network\RouterOs\RouterOsException;
use App\Services\Notification\BillingNotifier;
use App\Services\NotificationCenter\NotificationCenter;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Mesin tindakan jaringan (suspend / restore) — Phase 11.
 *
 * Aturan:
 * - satu layanan hanya boleh punya satu tindakan terbuka (idempoten);
 * - eksekusi hanya untuk tindakan yang sudah disetujui;
 * - status layanan berubah HANYA setelah perubahan di router terverifikasi;
 * - router gagal / tidak merespons = gagal, tidak pernah dianggap sukses;
 * - retry hanya untuk gagal koneksi, maksimal services.routeros.max_attempts;
 * - setiap langkah dicatat ke network_action_logs (tanpa kredensial).
 */
class NetworkActionService
{
    public function __construct(
        private PppoeService $pppoe,
        private AuditLogger $audit,
        private BillingNotifier $notifier,
    ) {}

    // ── Pengajuan & persetujuan ─────────────────────────────────────────

    /**
     * Ajukan tindakan. Bila layanan masih punya tindakan terbuka, tindakan itu
     * yang dikembalikan (tidak membuat duplikat).
     *
     * @param  array{reason?: string|null, source?: string, user?: User|null, auto_approve?: bool, billing_snapshot?: array|null, retry_of_id?: int|null}  $options
     *
     * @throws DomainException layanan belum dipetakan / status tidak sesuai
     */
    public function request(CustomerService $service, string $type, array $options = []): NetworkAction
    {
        if (! array_key_exists($type, NetworkAction::TYPES)) {
            throw new DomainException('Jenis tindakan tidak dikenal.');
        }

        $user = array_key_exists('user', $options) ? $options['user'] : Auth::user();
        $source = $options['source'] ?? 'manual';

        [$action, $created] = DB::transaction(function () use ($service, $type, $options, $user, $source) {
            // Serialisasi per layanan agar dua permintaan bersamaan tidak membuat dua tindakan.
            $locked = CustomerService::withTrashed()->whereKey($service->getKey())->lockForUpdate()->firstOrFail();

            $open = NetworkAction::query()
                ->where('customer_service_id', $locked->id)
                ->whereIn('status', NetworkAction::OPEN_STATUSES)
                ->first();

            if ($open) {
                return [$open, false];
            }

            $connection = ServiceConnection::with('router')->where('customer_service_id', $locked->id)->first();

            if (! $connection?->isMapped()) {
                throw new DomainException("Layanan {$locked->service_number} belum dipetakan ke PPPoE secret.");
            }

            if (! $connection->router?->is_active) {
                throw new DomainException("Router untuk layanan {$locked->service_number} nonaktif / tidak ada.");
            }

            if ($reason = $this->businessBlocker($locked, $type, $source)) {
                throw new DomainException("{$locked->service_number}: {$reason}");
            }

            $action = NetworkAction::create([
                'uuid' => (string) Str::uuid(),
                'customer_service_id' => $locked->id,
                'network_router_id' => $connection->network_router_id,
                'pppoe_username' => $connection->pppoe_username,
                'type' => $type,
                'method' => $type === NetworkAction::TYPE_SUSPEND ? $connection->router->suspendMethod() : null,
                'status' => NetworkAction::STATUS_PENDING_APPROVAL,
                'source' => $source,
                'reason' => $options['reason'] ?? null,
                'billing_snapshot' => $options['billing_snapshot'] ?? null,
                'requested_by' => $user?->getKey(),
                'retry_of_id' => $options['retry_of_id'] ?? null,
            ]);

            return [$action, true];
        });

        if ($created) {
            $this->log($action, 'requested', 'Diajukan ('.$action->sourceLabel().')'.($user ? ' oleh '.$user->name : '').'.');
            $this->audit->record('network.action_requested', 'network', $service, null, [
                'type' => $type,
                'source' => $source,
                'pppoe_username' => $action->pppoe_username,
                'reason' => $action->reason,
            ], $action->typeLabel().' · '.$service->service_number, ['network_action_id' => $action->id]);

            if (! empty($options['auto_approve'])) {
                $this->approve($action, $user);
            } else {
                ApprovalRequested::dispatch('network_action', $action->id, $user?->getKey());
            }
        }

        return $action->fresh();
    }

    /**
     * Setujui tindakan lalu masukkan ke antrian eksekusi.
     *
     * @throws DomainException tindakan tidak menunggu persetujuan
     */
    public function approve(NetworkAction $action, ?User $user = null): NetworkAction
    {
        $user ??= Auth::user();

        $updated = NetworkAction::query()
            ->whereKey($action->id)
            ->where('status', NetworkAction::STATUS_PENDING_APPROVAL)
            ->update([
                'status' => NetworkAction::STATUS_APPROVED,
                'approved_by' => $user?->getKey(),
                'approved_at' => now(),
                'updated_at' => now(),
            ]);

        if (! $updated) {
            throw new DomainException('Tindakan ini tidak sedang menunggu persetujuan.');
        }

        $action->refresh();
        $this->log($action, 'approved', 'Disetujui'.($user ? ' oleh '.$user->name : '').'; masuk antrian.');
        $this->audit->record('network.action_approved', 'network', $action->service, null, [
            'type' => $action->type,
            'pppoe_username' => $action->pppoe_username,
        ], $action->typeLabel().' · '.$action->service?->service_number, ['network_action_id' => $action->id]);
        ApprovalDecided::dispatch('network_action', $action->id, 'approved', $user?->getKey());

        $this->dispatch($action);

        return $action->fresh();
    }

    /** @throws DomainException */
    public function cancel(NetworkAction $action, ?User $user = null, ?string $reason = null): NetworkAction
    {
        $user ??= Auth::user();

        $updated = NetworkAction::query()
            ->whereKey($action->id)
            ->whereIn('status', [NetworkAction::STATUS_PENDING_APPROVAL, NetworkAction::STATUS_APPROVED])
            ->update([
                'status' => NetworkAction::STATUS_CANCELLED,
                'cancelled_by' => $user?->getKey(),
                'finished_at' => now(),
                'error' => $reason ? Str::limit($reason, 1000, '') : null,
                'updated_at' => now(),
            ]);

        if (! $updated) {
            throw new DomainException('Tindakan yang sedang berjalan atau sudah selesai tidak dapat dibatalkan.');
        }

        $action->refresh();
        $this->log($action, 'cancelled', 'Dibatalkan'.($user ? ' oleh '.$user->name : '').($reason ? ": {$reason}" : '.'));
        $this->audit->record('network.action_cancelled', 'network', $action->service, null, [
            'type' => $action->type,
            'reason' => $reason,
        ], $action->typeLabel().' · '.$action->service?->service_number, ['network_action_id' => $action->id]);
        ApprovalDecided::dispatch('network_action', $action->id, 'cancelled', $user?->getKey(), $reason);

        return $action;
    }

    /**
     * Ulangi tindakan gagal sebagai tindakan baru (langsung disetujui).
     *
     * @throws DomainException
     */
    public function retry(NetworkAction $action, ?User $user = null): NetworkAction
    {
        if ($action->status !== NetworkAction::STATUS_FAILED) {
            throw new DomainException('Hanya tindakan yang gagal yang dapat diulang.');
        }

        return $this->request($action->service, $action->type, [
            'source' => 'retry',
            'reason' => $action->reason,
            'billing_snapshot' => $action->billing_snapshot,
            'retry_of_id' => $action->id,
            'user' => $user,
            'auto_approve' => true,
        ]);
    }

    public function dispatch(NetworkAction $action): void
    {
        ExecuteNetworkAction::dispatch($action->id)->onQueue((string) config('services.routeros.queue', 'network'));
    }

    /**
     * Masukkan ulang tindakan yang disetujui tetapi belum tereksekusi (retry
     * terjadwal / job hilang) dan gagalkan tindakan yang macet "berjalan".
     *
     * @return array{dispatched: int, stalled: int}
     */
    public function recover(): array
    {
        $stalled = 0;

        NetworkAction::query()
            ->where('status', NetworkAction::STATUS_RUNNING)
            ->where('started_at', '<', now()->subMinutes(15))
            ->get()
            ->each(function (NetworkAction $action) use (&$stalled) {
                $stalled++;
                $this->fail($action, 'Eksekusi terhenti lebih dari 15 menit (worker mati?). Cek kondisi di router lalu ulangi.');
            });

        $due = NetworkAction::query()
            ->where('status', NetworkAction::STATUS_APPROVED)
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->where('updated_at', '<', now()->subMinute())
            ->orderBy('id')
            ->limit(100)
            ->get();

        $due->each(fn (NetworkAction $action) => $this->dispatch($action));

        return ['dispatched' => $due->count(), 'stalled' => $stalled];
    }

    // ── Eksekusi (dipanggil job) ────────────────────────────────────────

    public function execute(int $actionId): void
    {
        // Klaim atomik: hanya satu worker yang bisa menjalankan tindakan ini.
        $claimed = NetworkAction::query()
            ->whereKey($actionId)
            ->where('status', NetworkAction::STATUS_APPROVED)
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->update([
                'status' => NetworkAction::STATUS_RUNNING,
                'started_at' => now(),
                'attempts' => DB::raw('attempts + 1'),
                'updated_at' => now(),
            ]);

        if (! $claimed) {
            return;
        }

        $action = NetworkAction::with(['service.customer', 'service.connection.router', 'router'])->findOrFail($actionId);
        $this->log($action, 'started', "Percobaan ke-{$action->attempts} dimulai.");

        try {
            $this->perform($action);
        } catch (RouterOsConnectionException $e) {
            $this->handleConnectionFailure($action, $e);
        } catch (RouterOsException|DomainException $e) {
            $this->fail($action, $e->getMessage());
        } catch (Throwable $e) {
            report($e);
            $this->fail($action, 'Kesalahan sistem saat eksekusi ('.class_basename($e).').');
        } finally {
            $this->pppoe->client()->disconnect();
        }
    }

    private function perform(NetworkAction $action): void
    {
        $service = $action->service;
        $connection = $service?->connection;
        $router = $connection?->router;

        // 1. Aturan bisnis dicek ulang saat eksekusi (mis. toleransi diberikan setelah disetujui).
        if (! $service || $service->trashed()) {
            $this->cancelBySystem($action, 'Layanan sudah dihapus.');

            return;
        }

        if ($reason = $this->businessBlocker($service, $action->type, $action->source)) {
            $this->cancelBySystem($action, $reason);

            return;
        }

        // 2. Validasi pemetaan: harus sama dengan saat diajukan.
        if (! $connection?->isMapped()
            || (int) $connection->network_router_id !== (int) $action->network_router_id
            || $connection->pppoe_username !== $action->pppoe_username) {
            throw new DomainException('Pemetaan PPPoE berubah sejak tindakan diajukan. Ajukan ulang.');
        }

        if (! $router || ! $router->is_active) {
            throw new DomainException('Router nonaktif / tidak ada.');
        }

        // 3. Baca kondisi sebelum diubah.
        $secret = $this->pppoe->findSecret($router, $action->pppoe_username);

        if ($secret === null) {
            $connection->forceFill(['secret_exists' => false])->saveQuietly();

            throw new DomainException("Secret \"{$action->pppoe_username}\" tidak ditemukan di router {$router->name}.");
        }

        $sessions = $this->pppoe->activeSessions($router, $action->pppoe_username);
        $before = $this->state($secret, $sessions);
        $action->forceFill(['before_state' => $before])->save();
        $this->log($action, 'read', 'Kondisi awal dibaca.', $before);

        // 4. Terapkan perubahan (idempoten: hanya bila belum sesuai).
        $target = $action->type === NetworkAction::TYPE_SUSPEND
            ? $this->applySuspend($action, $router, $connection, $secret)
            : $this->applyRestore($action, $router, $connection, $secret);

        // 5. Putuskan sesi lama agar kondisi baru langsung berlaku.
        foreach ($sessions as $session) {
            try {
                $this->pppoe->removeActive($router, $session['.id']);
            } catch (RouterOsConnectionException $e) {
                throw $e;
            } catch (RouterOsException) {
                // Sesi sudah putus sendiri: tidak masalah.
            }
        }

        if ($sessions !== []) {
            $this->log($action, 'disconnect', count($sessions).' sesi aktif diputus.');
        }

        // 6. Verifikasi dengan membaca ulang dari router.
        $afterSecret = $this->pppoe->findSecret($router, $action->pppoe_username);
        $afterSessions = $this->pppoe->activeSessions($router, $action->pppoe_username);
        $after = $afterSecret ? $this->state($afterSecret, $afterSessions) : ['exists' => false];
        $action->forceFill(['after_state' => $after])->save();

        if ($problem = $this->verificationProblem($action, $router, $target, $after, $before)) {
            throw new DomainException('Verifikasi gagal: '.$problem);
        }

        $this->log($action, 'verified', 'Kondisi router sesuai target.', $after);
        $this->succeed($action, $service, $connection, $router, $afterSecret, $afterSessions);
    }

    /** @return array{profile?: string|null, disabled?: bool} target kondisi secret */
    private function applySuspend(NetworkAction $action, NetworkRouter $router, ServiceConnection $connection, array $secret): array
    {
        if ($action->method === NetworkAction::METHOD_PROFILE) {
            $isolation = (string) $router->isolation_profile;

            if ($isolation === '') {
                throw new DomainException('Router belum punya profile isolir; ubah pengaturan router atau ajukan ulang.');
            }

            if (($secret['profile'] ?? null) !== $isolation) {
                // Simpan profile asal untuk restore.
                $connection->forceFill(['original_profile' => $secret['profile'] ?? null])->saveQuietly();
                $this->pppoe->setProfile($router, $secret['.id'], $isolation);
                $this->log($action, 'write', "Profile diganti {$secret['profile']} → {$isolation}.");
            } else {
                $this->log($action, 'write', 'Secret sudah memakai profile isolir; tidak ada perubahan.');
            }

            return ['profile' => $isolation];
        }

        if (! PppoeService::isDisabled($secret)) {
            $this->pppoe->setDisabled($router, $secret['.id'], true);
            $this->log($action, 'write', 'Secret dinonaktifkan (disabled=yes).');
        } else {
            $this->log($action, 'write', 'Secret sudah disabled; tidak ada perubahan.');
        }

        return ['disabled' => true];
    }

    private function applyRestore(NetworkAction $action, NetworkRouter $router, ServiceConnection $connection, array $secret): array
    {
        $target = ['disabled' => false];
        $isolation = $router->isolation_profile;

        if (filled($isolation) && ($secret['profile'] ?? null) === $isolation) {
            $original = $connection->original_profile ?: $this->originalFromHistory($action);

            if (! filled($original) || $original === $isolation) {
                throw new DomainException('Profile asal sebelum isolir tidak diketahui. Ubah profile secret manual di router lalu jalankan sinkronisasi.');
            }

            $this->pppoe->setProfile($router, $secret['.id'], $original);
            $this->log($action, 'write', "Profile dikembalikan {$isolation} → {$original}.");
            $target['profile'] = $original;
        }

        if (PppoeService::isDisabled($secret)) {
            $this->pppoe->setDisabled($router, $secret['.id'], false);
            $this->log($action, 'write', 'Secret diaktifkan kembali (disabled=no).');
        }

        if (! isset($target['profile']) && ! PppoeService::isDisabled($secret)) {
            $this->log($action, 'write', 'Secret sudah normal; tidak ada perubahan.');
        }

        return $target;
    }

    /** Profile asal dari tindakan suspend sukses terakhir. */
    private function originalFromHistory(NetworkAction $action): ?string
    {
        return NetworkAction::query()
            ->where('customer_service_id', $action->customer_service_id)
            ->where('type', NetworkAction::TYPE_SUSPEND)
            ->where('status', NetworkAction::STATUS_SUCCEEDED)
            ->latest('id')
            ->first()?->before_state['profile'] ?? null;
    }

    private function verificationProblem(NetworkAction $action, NetworkRouter $router, array $target, array $after, array $before): ?string
    {
        if (! ($after['exists'] ?? false)) {
            return 'secret tidak ditemukan saat verifikasi.';
        }

        if (array_key_exists('profile', $target) && $after['profile'] !== $target['profile']) {
            return "profile masih {$after['profile']}, seharusnya {$target['profile']}.";
        }

        if (array_key_exists('disabled', $target) && $after['disabled'] !== $target['disabled']) {
            return $target['disabled'] ? 'secret masih aktif.' : 'secret masih disabled.';
        }

        if ($action->type === NetworkAction::TYPE_RESTORE && filled($router->isolation_profile) && $after['profile'] === $router->isolation_profile) {
            return 'secret masih memakai profile isolir.';
        }

        $stillConnected = array_intersect($before['session_ids'], $after['session_ids']);

        if ($stillConnected !== []) {
            return 'sesi lama masih tersambung.';
        }

        if ($action->method === NetworkAction::METHOD_DISABLE && $action->type === NetworkAction::TYPE_SUSPEND && $after['sessions'] > 0) {
            return 'masih ada sesi aktif padahal secret disabled.';
        }

        return null;
    }

    private function succeed(
        NetworkAction $action,
        CustomerService $service,
        ServiceConnection $connection,
        NetworkRouter $router,
        array $secret,
        array $sessions,
    ): void {
        DB::transaction(function () use ($action, $service, $connection, $router, $secret, $sessions) {
            app(NetworkSyncService::class)->applySecret($connection, $router, $secret);
            $connection->forceFill([
                'ppp_online' => $sessions !== [],
                'ppp_address' => $sessions[0]['address'] ?? null,
                'ppp_uptime' => \App\Support\RouterOsUptime::days($sessions[0]['uptime'] ?? null),
                'last_synced_at' => now(),
            ])->saveQuietly();

            // Status bisnis baru berubah setelah router terverifikasi.
            if ($action->type === NetworkAction::TYPE_SUSPEND && $service->status === CustomerService::STATUS_ACTIVE) {
                $service->update([
                    'status' => CustomerService::STATUS_SUSPENDED,
                    'suspension_tolerance_until' => null,
                    'suspension_tolerance_note' => null,
                ]);
            } elseif ($action->type === NetworkAction::TYPE_RESTORE && $service->status === CustomerService::STATUS_SUSPENDED) {
                $service->update(['status' => CustomerService::STATUS_ACTIVE]);
            }

            $action->forceFill([
                'status' => NetworkAction::STATUS_SUCCEEDED,
                'verified_at' => now(),
                'finished_at' => now(),
                'next_attempt_at' => null,
                'error' => null,
            ])->save();
        });

        $this->log($action, 'succeeded', 'Selesai. Status layanan: '.$service->fresh()->status.'.');
        $this->audit->record('network.action_succeeded', 'network', $service, null, [
            'type' => $action->type,
            'pppoe_username' => $action->pppoe_username,
            'service_status' => $service->fresh()->status,
        ], $action->typeLabel().' · '.$service->service_number, ['network_action_id' => $action->id]);

        // Peringatan "gagal" dari percobaan sebelumnya untuk layanan ini tidak berlaku lagi.
        rescue(fn () => app(NotificationCenter::class)->closeAlerts($action->getMorphClass(),
            NetworkAction::query()->where('customer_service_id', $service->id)->where('status', NetworkAction::STATUS_FAILED)->pluck('id')));
    }

    private function handleConnectionFailure(NetworkAction $action, RouterOsConnectionException $e): void
    {
        $max = max(1, (int) config('services.routeros.max_attempts', 3));

        if (! $e->retryable || $action->attempts >= $max) {
            $this->fail($action, $e->getMessage());

            return;
        }

        $delayMinutes = 2 ** ($action->attempts - 1); // 1, 2, 4 menit

        $action->forceFill([
            'status' => NetworkAction::STATUS_APPROVED,
            'next_attempt_at' => now()->addMinutes($delayMinutes),
            'error' => Str::limit($e->getMessage(), 1000, ''),
        ])->save();

        $this->log($action, 'retry', "Router tidak dapat dihubungi; dicoba lagi dalam {$delayMinutes} menit.", ['error' => $e->getMessage()], 'warning');
    }

    private function fail(NetworkAction $action, string $message): void
    {
        $action->forceFill([
            'status' => NetworkAction::STATUS_FAILED,
            'finished_at' => now(),
            'next_attempt_at' => null,
            'error' => Str::limit($message, 1000, ''),
        ])->save();

        $this->log($action, 'failed', $message, null, 'error');
        $this->audit->record('network.action_failed', 'network', $action->service, null, [
            'type' => $action->type,
            'pppoe_username' => $action->pppoe_username,
            'error' => $message,
        ], $action->typeLabel().' · '.$action->service?->service_number, ['network_action_id' => $action->id]);

        rescue(fn () => $this->notifier->networkActionFailed($action), report: false);

        // Notification Center: pengaju & penyetuju tindakan ini (bukan semua admin).
        ActivityOccurred::dispatch(array_values(array_filter([$action->requested_by, $action->approved_by])), [
            'category' => 'system',
            'type' => 'network_action.failed',
            'module' => 'network',
            'priority' => 'high',
            'title' => $action->typeLabel().' '.$action->service?->service_number.' gagal',
            'body' => Str::limit($message, 300),
            'reference' => $action->service?->service_number,
            'url' => route('network.actions.show', $action),
            'subject_type' => $action->getMorphClass(),
            'subject_id' => $action->id,
            'actor_name' => 'Sistem',
            'dedupe_key' => 'network_action.failed:'.$action->id,
        ]);
    }

    private function cancelBySystem(NetworkAction $action, string $reason): void
    {
        $action->forceFill([
            'status' => NetworkAction::STATUS_CANCELLED,
            'finished_at' => now(),
            'error' => Str::limit($reason, 1000, ''),
        ])->save();

        $this->log($action, 'cancelled', "Dibatalkan sistem: {$reason}", null, 'warning');
        $this->audit->record('network.action_cancelled', 'network', $action->service, null, [
            'type' => $action->type,
            'reason' => $reason,
        ], $action->typeLabel().' · '.$action->service?->service_number, ['network_action_id' => $action->id]);
        ApprovalDecided::dispatch('network_action', $action->id, 'cancelled', null, $reason);
    }

    /** Alasan tindakan tidak boleh dijalankan untuk status layanan saat ini (null = boleh). */
    public function businessBlocker(CustomerService $service, string $type, string $source): ?string
    {
        if ($type === NetworkAction::TYPE_SUSPEND) {
            $allowed = $source === 'archive'
                ? [CustomerService::STATUS_ACTIVE, CustomerService::STATUS_TERMINATED]
                : [CustomerService::STATUS_ACTIVE];

            if (! in_array($service->status, $allowed, true)) {
                return 'status layanan '.$service->status.', bukan aktif.';
            }

            // Sama dengan kandidat suspend: toleransi berlaku selama tanggalnya > sekarang.
            if ($source !== 'archive' && $service->suspension_tolerance_until?->isFuture()) {
                return 'layanan sedang diberi toleransi sampai '.$service->suspension_tolerance_until->format('d/m/Y').'.';
            }

            return null;
        }

        return $service->status === CustomerService::STATUS_SUSPENDED
            ? null
            : 'status layanan '.$service->status.', bukan suspend.';
    }

    /**
     * @param  array<string, string>  $secret
     * @param  list<array<string, string>>  $sessions
     */
    private function state(array $secret, array $sessions): array
    {
        return [
            'exists' => true,
            'secret_id' => $secret['.id'] ?? null,
            'profile' => $secret['profile'] ?? null,
            'disabled' => PppoeService::isDisabled($secret),
            'sessions' => count($sessions),
            'session_ids' => array_values(array_filter(array_column($sessions, '.id'))),
            'address' => $sessions[0]['address'] ?? null,
        ];
    }

    /** @param array<string, mixed>|null $context */
    private function log(NetworkAction $action, string $step, string $message, ?array $context = null, string $level = 'info'): void
    {
        NetworkActionLog::create([
            'network_action_id' => $action->id,
            'step' => $step,
            'level' => $level,
            'message' => Str::limit($message, 1000, ''),
            'context' => $context,
        ]);
    }
}
