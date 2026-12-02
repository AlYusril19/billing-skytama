<?php

namespace App\Listeners\NotificationCenter;

use App\Events\NotificationCenter\ApprovalDecided;
use App\Services\NotificationCenter\ApprovalSources;
use App\Services\NotificationCenter\NotificationCenter;

/** Keputusan approval → status di notifikasi tugas diperbarui + kabar ke pengaju. */
class SyncApprovalDecision
{
    public function __construct(private ApprovalSources $sources, private NotificationCenter $center) {}

    public function handle(ApprovalDecided $event): void
    {
        rescue(fn () => $this->center->approvalDecided(
            $this->sources->get($event->source),
            $event->subjectId,
            $event->status,
            $event->actorId,
            $event->note,
        ));
    }
}
