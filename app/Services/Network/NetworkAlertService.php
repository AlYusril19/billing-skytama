<?php

namespace App\Services\Network;

use App\Models\NetworkMonitorEvent;
use App\Models\NetworkRouter;
use App\Models\UserNotification;
use App\Services\Notification\BillingNotifier;
use App\Services\NotificationCenter\NotificationCenter;

/**
 * Notifikasi gangguan jaringan ke dua kanal sekaligus:
 * - web  : Pusat Notifikasi untuk user ber-permission network.view / network.monitoring.view;
 * - Telegram : grup jaringan (telegram_network_chat_ids, kosong = chat admin).
 *
 * Client yang down sendiri TIDAK dikirim per orang (hanya tampil di web & API);
 * yang dikirim: router down/pulih dan dugaan gangguan massal per desa / router.
 */
class NetworkAlertService
{
    public function __construct(
        private BillingNotifier $notifier,
        private NotificationCenter $center,
    ) {}

    public function routerDown(NetworkRouter $router, NetworkMonitorEvent $event): void
    {
        $since = $this->time($event->started_at);

        $this->notifier->routerOffline($router);
        $this->web($event, 'high', UserNotification::CATEGORY_SYSTEM,
            "Router {$router->name} tidak merespons",
            "Tidak dapat dihubungi sejak {$since}. ".(string) $router->last_error,
            "router_down:{$event->id}");
    }

    public function routerRecovered(NetworkRouter $router, NetworkMonitorEvent $event): void
    {
        $duration = NetworkMonitorEvent::humanDuration((int) $event->duration_seconds);

        $this->notifier->networkTelegram(
            "🟢 Router {$router->name} kembali online\nLama gangguan: {$duration}\nSesi PPPoE aktif: ".($router->active_sessions ?? '-'),
            "router_up:{$event->id}"
        );
        $this->center->closeAlerts(NetworkMonitorEvent::class, [$event->id]);
        $this->web($event, 'normal', UserNotification::CATEGORY_ACTIVITY,
            "Router {$router->name} kembali online",
            "Lama gangguan {$duration}.",
            "router_up:{$event->id}");
    }

    public function areaDown(NetworkMonitorEvent $event): void
    {
        $what = $this->areaName($event);
        $down = (int) ($event->details['down'] ?? 0);
        $total = (int) ($event->details['total'] ?? 0);

        $this->notifier->networkTelegram(
            "🟠 Kemungkinan gangguan {$what}\n{$down} dari {$total} client down (sejak ".$this->time($event->started_at).')',
            "area_down:{$event->id}"
        );
        $this->web($event, 'high', UserNotification::CATEGORY_SYSTEM,
            "Kemungkinan gangguan {$what}",
            "{$down} dari {$total} client down.",
            "area_down:{$event->id}");
    }

    public function areaRecovered(NetworkMonitorEvent $event): void
    {
        $what = $this->areaName($event);
        $duration = NetworkMonitorEvent::humanDuration((int) $event->duration_seconds);

        $this->notifier->networkTelegram("🟢 Gangguan {$what} sudah pulih\nLama gangguan: {$duration}", "area_up:{$event->id}");
        $this->center->closeAlerts(NetworkMonitorEvent::class, [$event->id]);
        $this->web($event, 'normal', UserNotification::CATEGORY_ACTIVITY,
            "Gangguan {$what} sudah pulih",
            "Lama gangguan {$duration}.",
            "area_up:{$event->id}");
    }

    private function web(NetworkMonitorEvent $event, string $priority, string $category, string $title, string $body, string $dedupe): void
    {
        $users = $this->center->usersWithPermission('network.view')
            ->merge($this->center->usersWithPermission('network.monitoring.view'))
            ->unique();

        $filters = match ($event->kind) {
            NetworkMonitorEvent::KIND_ROUTER => ['router_id' => $event->network_router_id],
            NetworkMonitorEvent::KIND_AREA => $event->group_type === 'router'
                ? ['router_id' => $event->group_key]
                : ['village' => $event->group_key, 'group' => 'village'],
            default => [],
        };

        $this->center->send($users, [
            'category' => $category,
            'type' => 'network_'.$event->kind,
            'module' => 'network',
            'priority' => $priority,
            'title' => $title,
            'body' => $body,
            'reference' => $event->label,
            'url' => route('network.monitoring.index', $filters),
            'subject_type' => NetworkMonitorEvent::class,
            'subject_id' => $event->id,
            'dedupe_key' => $dedupe,
        ]);
    }

    private function areaName(NetworkMonitorEvent $event): string
    {
        return ($event->group_type === 'router' ? 'router ' : 'Desa ').$event->label;
    }

    private function time($at): string
    {
        return $at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? '-';
    }
}
