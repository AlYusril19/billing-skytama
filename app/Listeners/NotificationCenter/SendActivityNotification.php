<?php

namespace App\Listeners\NotificationCenter;

use App\Events\NotificationCenter\ActivityOccurred;
use App\Services\NotificationCenter\NotificationCenter;

/** Notifikasi aktivitas / sistem langsung ke penerima yang ditentukan modul asal. */
class SendActivityNotification
{
    public function __construct(private NotificationCenter $center) {}

    public function handle(ActivityOccurred $event): void
    {
        rescue(fn () => $this->center->send($event->userIds, $event->notification));
    }
}
