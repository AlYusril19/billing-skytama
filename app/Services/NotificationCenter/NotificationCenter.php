<?php

namespace App\Services\NotificationCenter;

use App\Models\User;
use App\Models\UserNotification;
use App\Services\NotificationCenter\Sources\ApprovalSource;
use App\Support\Permissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;

/**
 * Penulis notifikasi in-app & penentu penerima.
 *
 * Penerima selalu dihitung dari permission / aturan bisnis (bukan broadcast). Notifikasi tidak
 * pernah memberi akses: halaman tujuan tetap dijaga middleware `perm:` modul asalnya.
 */
class NotificationCenter
{
    private const ALLOWED = [
        'category', 'type', 'module', 'priority', 'title', 'body', 'reference', 'url',
        'subject_type', 'subject_id', 'approval_status', 'action_permission', 'actor_id', 'actor_name', 'dedupe_key',
    ];

    public function __construct(private ApprovalSources $sources) {}

    /**
     * Simpan satu notifikasi untuk tiap user. Duplikat (user + dedupe_key sama) diabaikan.
     *
     * @param  iterable<int>  $userIds
     * @param  array<string, mixed>  $payload
     * @return int jumlah baris baru
     */
    public function send(iterable $userIds, array $payload): int
    {
        $ids = collect($userIds)->filter()->map(fn ($id) => (int) $id)->unique()->values();
        if ($ids->isEmpty()) {
            return 0;
        }

        // User nonaktif tidak menerima notifikasi apa pun (semua notifikasi lewat sini).
        $ids = User::query()->active()->whereIn('id', $ids->all())->pluck('id')->values();
        if ($ids->isEmpty()) {
            return 0;
        }

        $base = array_intersect_key($payload, array_flip(self::ALLOWED)) + [
            'priority' => 'normal',
            'module' => 'system',
            'category' => UserNotification::CATEGORY_ACTIVITY,
        ];

        if (! array_key_exists($base['category'], UserNotification::CATEGORIES)) {
            throw new \InvalidArgumentException('Kategori notifikasi tidak dikenal: '.$base['category']);
        }

        $base['title'] = Str::limit((string) ($base['title'] ?? ''), 157);
        $base['body'] = isset($base['body']) ? Str::limit((string) $base['body'], 1000) : null;
        $base['reference'] = isset($base['reference']) ? Str::limit((string) $base['reference'], 80, '') : null;
        $base['url'] = isset($base['url']) ? $this->internalPath((string) $base['url']) : null;
        $base['actor_name'] = isset($base['actor_name']) ? Str::limit((string) $base['actor_name'], 117) : null;

        $now = now();
        $rows = $ids->map(fn (int $id) => array_merge(
            array_fill_keys(self::ALLOWED, null),
            $base,
            ['user_id' => $id, 'created_at' => $now, 'updated_at' => $now],
        ))->all();

        $inserted = 0;
        foreach (array_chunk($rows, 200) as $chunk) {
            $inserted += UserNotification::query()->insertOrIgnore($chunk);
        }

        return $inserted;
    }

    /**
     * Kirim tugas approval ke semua user yang berhak menindaknya.
     *
     * @return int jumlah penerima baru
     */
    public function approvalRequested(ApprovalSource $source, Model $subject, ?int $actorId = null): int
    {
        if ($source->status($subject) !== UserNotification::APPROVAL_PENDING) {
            return 0; // sudah diputuskan sebelum listener berjalan
        }

        // Objek yang sama diajukan lagi: tugas lamanya dibuka kembali (dedupe_key-nya sama).
        $this->syncApprovalStatus($subject->getMorphClass(), (int) $subject->getKey(), UserNotification::APPROVAL_PENDING);

        $exclude = array_merge($source->excludedApproverIds($subject), array_filter([$actorId]));
        $recipients = $this->usersWithPermission($source->permission())->diff($exclude);

        return $this->send($recipients, [
            'category' => UserNotification::CATEGORY_APPROVAL,
            'type' => $source->key().'.requested',
            'module' => $source->module(),
            'priority' => $source->priority($subject),
            'title' => $source->title($subject),
            'body' => $source->body($subject),
            'reference' => $source->reference($subject),
            'url' => $source->reviewUrl($subject),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'approval_status' => UserNotification::APPROVAL_PENDING,
            'action_permission' => $source->permission(),
            'actor_id' => $source->requesterId($subject),
            'actor_name' => $source->requesterName($subject) ?? ($actorId ? User::find($actorId)?->name : 'Sistem'),
            'dedupe_key' => 'approval:'.$source->key().':'.$subject->getKey(),
        ]);
    }

    /**
     * Keputusan approval: semua notifikasi tugasnya selesai dan pindah ke Riwayat, lalu
     * pengaju diberi kabar. Tidak ada notifikasi untuk diri sendiri.
     */
    public function approvalDecided(ApprovalSource $source, int $subjectId, string $status, ?int $actorId = null, ?string $note = null): void
    {
        $morph = (new ($source->model()))->getMorphClass();
        $this->syncApprovalStatus($morph, $subjectId, $status);

        $subject = $source->model()::query()->find($subjectId);
        $requester = $subject ? $source->requesterId($subject) : null;
        if (! $subject || ! $requester || $requester === $actorId) {
            return;
        }

        $actor = $actorId ? User::find($actorId) : null;
        $this->send([$requester], [
            'category' => UserNotification::CATEGORY_ACTIVITY,
            'type' => $source->key().'.'.$status,
            'module' => $source->module(),
            'priority' => $status === 'rejected' ? 'high' : 'normal',
            'title' => $source->decisionTitle($subject, $status),
            'body' => trim(($actor ? 'Oleh '.$actor->name : 'Oleh sistem').($note ? ' — '.$note : '')),
            'reference' => $source->reference($subject),
            'url' => $source->requesterUrl($subject),
            'subject_type' => $morph,
            'subject_id' => $subjectId,
            'approval_status' => $status,
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'Sistem',
            'dedupe_key' => 'decision:'.$source->key().':'.$subjectId.':'.$status,
        ]);
    }

    /**
     * Samakan status approval semua notifikasi untuk objek ini (dipakai listener & penyegaran tampilan).
     * Sudah diputuskan = selesai: pindah ke Riwayat untuk semua penerima. Hanya berlaku saat statusnya
     * berubah, sehingga notifikasi yang dikembalikan user dari Riwayat tidak terarsip lagi.
     */
    public function syncApprovalStatus(string $subjectType, int $subjectId, string $status): int
    {
        $closedAt = $status === UserNotification::APPROVAL_PENDING ? null : now();

        return UserNotification::query()
            ->where('subject_type', $subjectType)->where('subject_id', $subjectId)
            ->where('category', UserNotification::CATEGORY_APPROVAL)
            ->where(fn ($q) => $q->whereNull('approval_status')->orWhere('approval_status', '!=', $status))
            ->update(['approval_status' => $status, 'archived_at' => $closedAt, 'read_at' => $closedAt, 'updated_at' => now()]);
    }

    /**
     * Masalahnya sudah beres (router pulih, tindakan jaringan akhirnya berhasil): peringatan
     * kategori "system" untuk objek itu pindah ke Riwayat.
     *
     * @param  iterable<int>  $subjectIds
     */
    public function closeAlerts(string $subjectType, iterable $subjectIds): int
    {
        return UserNotification::query()
            ->where('subject_type', $subjectType)->whereIn('subject_id', collect($subjectIds)->all())
            ->where('category', UserNotification::CATEGORY_SYSTEM)
            ->whereNull('archived_at')
            ->update(['archived_at' => now(), 'read_at' => now(), 'updated_at' => now()]);
    }

    /**
     * ID user aktif yang memiliki permission (lewat role / langsung) + superadmin (Gudang maupun role).
     *
     * @return Collection<int, int>
     */
    public function usersWithPermission(string $permission): Collection
    {
        $query = User::query()->active();

        $exists = Permission::query()->where('name', $permission)->where('guard_name', 'web')->exists();

        return $query->where(function ($q) use ($permission, $exists) {
            $q->whereRaw('LOWER(role) = ?', [Permissions::SUPERADMIN])
                ->orWhereHas('roles', fn ($r) => $r->where('name', Permissions::SUPERADMIN));
            if ($exists) {
                $q->orWhereHas('roles.permissions', fn ($p) => $p->where('name', $permission))
                    ->orWhereHas('permissions', fn ($p) => $p->where('name', $permission));
            }
        })->pluck('id')->map(fn ($id) => (int) $id)->values();
    }

    /** Hanya path internal yang disimpan (tautan tidak bisa diarahkan ke situs lain). */
    private function internalPath(string $url): ?string
    {
        $parts = parse_url($url);
        if ($parts === false) {
            return null;
        }

        $path = '/'.ltrim($parts['path'] ?? '/', '/');

        // Disimpan relatif terhadap root aplikasi (aman bila aplikasi dipasang di subfolder).
        $root = rtrim((string) parse_url(url('/'), PHP_URL_PATH), '/');
        if ($root !== '' && str_starts_with($path, $root.'/')) {
            $path = substr($path, strlen($root));
        }

        return Str::limit($path.(isset($parts['query']) ? '?'.$parts['query'] : '').(isset($parts['fragment']) ? '#'.$parts['fragment'] : ''), 500, '');
    }
}
