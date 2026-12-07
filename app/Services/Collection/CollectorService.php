<?php

namespace App\Services\Collection;

use App\Models\CollectionAssignment;
use App\Models\CollectionTeam;
use App\Models\CollectionVillagePic;
use App\Models\Collector;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Permissions;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Petugas & tim kolektif. Memakai user existing (dari Gudang) — tidak ada akun baru.
 * Menunjuk petugas otomatis memberi role `kolektif` bila user belum bisa membuka
 * dashboard petugas; role lain milik user tidak diubah.
 */
class CollectorService
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * User yang boleh mencatat pembayaran langsung (admin, operator, superadmin, atau
     * role lain dengan payments.create) TIDAK boleh menjadi petugas kolektif: mereka
     * menangani pembayaran tanpa persetujuan siapa pun, sedangkan setoran kolektif
     * wajib disahkan admin / operator.
     */
    public static function ineligibleReason(User $user): ?string
    {
        if (! $user->isActive()) {
            return 'Akun '.$user->name.' nonaktif, sehingga tidak bisa ditunjuk / diberi tugas.';
        }

        return $user->canAny(Permissions::PAYMENT_AUTHORITY)
            ? $user->name.' punya hak mencatat / mengesahkan / memverifikasi pembayaran (admin, operator, finance), sehingga tidak boleh menjadi petugas kolektif.'
            : null;
    }

    public function appoint(User $user, ?int $teamId, ?string $notes, User $actor): Collector
    {
        if ($reason = self::ineligibleReason($user)) {
            throw new DomainException($reason);
        }

        return DB::transaction(function () use ($user, $teamId, $notes, $actor) {
            $collector = Collector::firstOrNew(['user_id' => $user->id]);
            if ($collector->exists && $collector->is_active) {
                throw new DomainException($user->name.' sudah menjadi petugas kolektif.');
            }

            $collector->fill([
                'team_id' => $teamId,
                'is_active' => true,
                'notes' => $notes,
                'activated_at' => now(),
                'deactivated_at' => null,
                'updated_by' => $actor->id,
            ]);
            $collector->created_by ??= $actor->id;
            $collector->save();

            if (! $user->isSuperAdmin() && ! $user->can('collection.tasks')) {
                $user->assignRole(Permissions::COLLECTOR);
                $this->audit->record('access.user_roles_updated', 'access', $user, null, ['added_role' => Permissions::COLLECTOR],
                    'Role kolektif diberikan saat ditunjuk sebagai petugas', [], $actor);
            }

            return $collector;
        });
    }

    public function update(Collector $collector, ?int $teamId, ?string $notes, User $actor): Collector
    {
        $collector->update(['team_id' => $teamId, 'notes' => $notes, 'updated_by' => $actor->id]);

        return $collector;
    }

    /**
     * Nonaktifkan petugas. Ditolak bila masih memegang penugasan aktif atau PIC desa,
     * agar tidak ada pelanggan yang tertinggal tanpa petugas.
     */
    public function deactivate(Collector $collector, User $actor): Collector
    {
        $active = CollectionAssignment::active()->where('collector_user_id', $collector->user_id)->count();
        $pics = CollectionVillagePic::whereNull('ended_at')->where('collector_user_id', $collector->user_id)->count();
        if ($active > 0 || $pics > 0) {
            throw new DomainException("Pindahkan dulu {$active} penugasan aktif dan {$pics} PIC desa milik petugas ini.");
        }

        $collector->update(['is_active' => false, 'deactivated_at' => now(), 'updated_by' => $actor->id]);

        return $collector;
    }

    public function saveTeam(CollectionTeam $team, array $data, User $actor): CollectionTeam
    {
        $team->fill($data + ['updated_by' => $actor->id]);
        $team->created_by ??= $actor->id;
        $team->save();

        return $team;
    }
}
