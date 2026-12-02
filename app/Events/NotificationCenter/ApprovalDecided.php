<?php

namespace App\Events\NotificationCenter;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Facades\Auth;

/**
 * Persetujuan di modul asal sudah diputuskan (disetujui / ditolak / dibatalkan / diperiksa).
 * Listener menyinkronkan status approval pada notifikasi penerima & memberi kabar ke pengaju.
 *
 * $status: approved | rejected | cancelled | resolved.
 */
class ApprovalDecided implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public ?int $actorId;

    public function __construct(
        public string $source,
        public int $subjectId,
        public string $status,
        ?int $actorId = null,
        public ?string $note = null,
    ) {
        $this->actorId = $actorId ?? Auth::id();
    }
}
