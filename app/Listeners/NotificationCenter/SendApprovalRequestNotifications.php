<?php

namespace App\Listeners\NotificationCenter;

use App\Events\NotificationCenter\ApprovalRequested;
use App\Services\NotificationCenter\ApprovalSources;
use App\Services\NotificationCenter\NotificationCenter;

/** Tugas approval baru → notifikasi ke user yang memiliki permission penindaknya. */
class SendApprovalRequestNotifications
{
    public function __construct(private ApprovalSources $sources, private NotificationCenter $center) {}

    public function handle(ApprovalRequested $event): void
    {
        // Notifikasi hanya pelengkap: kegagalannya tidak boleh menggagalkan proses bisnis.
        rescue(function () use ($event) {
            $source = $this->sources->get($event->source);
            $subject = $source->model()::query()->find($event->subjectId);

            if ($subject) {
                $this->center->approvalRequested($source, $subject, $event->actorId);
            }
        });
    }
}
