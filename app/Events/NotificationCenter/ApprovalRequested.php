<?php

namespace App\Events\NotificationCenter;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Facades\Auth;

/**
 * Ada objek baru yang menunggu persetujuan di modul asal (setoran, cetak ulang, jaringan, ...).
 *
 * ShouldDispatchAfterCommit: bila dipicu di dalam DB::transaction, listener baru berjalan
 * setelah commit; bila transaksi gagal / di-rollback, event dibuang (tidak ada notifikasi).
 *
 * $source = kunci di App\Services\NotificationCenter\ApprovalSources.
 */
class ApprovalRequested implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public ?int $actorId;

    public function __construct(public string $source, public int $subjectId, ?int $actorId = null)
    {
        $this->actorId = $actorId ?? Auth::id();
    }
}
