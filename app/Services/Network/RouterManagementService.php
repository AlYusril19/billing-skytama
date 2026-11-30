<?php

namespace App\Services\Network;

use App\Models\NetworkAction;
use App\Models\NetworkRouter;
use App\Models\ServiceConnection;
use DomainException;
use Illuminate\Support\Facades\Auth;

/**
 * Kelola router MikroTik. Password API hanya diganti bila diisi
 * (kosong saat edit = tetap memakai password lama).
 */
class RouterManagementService
{
    public function __construct(private NetworkMonitoringService $monitoring) {}

    /** @param array<string, mixed> $data */
    public function create(array $data): NetworkRouter
    {
        return NetworkRouter::create($this->normalize($data) + [
            'created_by' => Auth::id(),
            'updated_by' => Auth::id(),
        ]);
    }

    /** @param array<string, mixed> $data */
    public function update(NetworkRouter $router, array $data): NetworkRouter
    {
        $data = $this->normalize($data);

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        $router->fill($data + ['updated_by' => Auth::id()])->save();

        return $router;
    }

    /** @throws DomainException router masih dipakai */
    public function delete(NetworkRouter $router): void
    {
        if (ServiceConnection::where('network_router_id', $router->id)->exists()) {
            throw new DomainException('Router masih dipakai pemetaan layanan. Pindahkan / hapus pemetaannya dahulu, atau nonaktifkan router.');
        }

        if ($router->actions()->whereIn('status', NetworkAction::OPEN_STATUSES)->exists()) {
            throw new DomainException('Router masih punya tindakan jaringan yang belum selesai.');
        }

        $router->delete();
    }

    /** Tes koneksi + login + baca identitas (sekaligus health check). */
    public function test(NetworkRouter $router): array
    {
        return $this->monitoring->poll($router, Auth::id(), alert: false);
    }

    /** @param array<string, mixed> $data */
    private function normalize(array $data): array
    {
        foreach (['use_ssl', 'is_active'] as $flag) {
            if (array_key_exists($flag, $data)) {
                $data[$flag] = (bool) $data[$flag];
            }
        }

        if (array_key_exists('isolation_profile', $data)) {
            $data['isolation_profile'] = filled($data['isolation_profile']) ? trim((string) $data['isolation_profile']) : null;
        }

        return $data;
    }
}
