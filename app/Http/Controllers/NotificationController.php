<?php

namespace App\Http\Controllers;

use App\Http\Requests\SendTestNotificationRequest;
use App\Models\Billing;
use App\Models\NotificationLog;
use App\Services\Notification\BillingNotifier;
use App\Services\Notification\NotificationQueryService;
use App\Services\Notification\NotificationService;
use App\Services\Notification\NotificationSettings;
use Illuminate\Http\Request;

/**
 * Phase 8 — log & antrian notifikasi WhatsApp / Telegram.
 */
class NotificationController extends Controller
{
    public function __construct(
        private NotificationService $notifications,
        private NotificationQueryService $query,
        private NotificationSettings $settings,
    ) {}

    public function index(Request $request)
    {
        return view('notifications.index', [
            'logs' => $this->query->filter($request->only([
                'status', 'channel', 'type', 'search', 'date_from', 'date_to',
            ])),
            'statusCounts' => $this->query->statusCounts(),
            'channels' => [
                NotificationLog::CHANNEL_WHATSAPP => [
                    'enabled' => $this->settings->whatsappEnabled(),
                    'driver' => $this->notifications->driver(NotificationLog::CHANNEL_WHATSAPP),
                ],
                NotificationLog::CHANNEL_TELEGRAM => [
                    'enabled' => $this->settings->telegramEnabled(),
                    'driver' => $this->notifications->driver(NotificationLog::CHANNEL_TELEGRAM),
                ],
            ],
        ]);
    }

    /** Kirim sekarang seluruh antrian (tanpa menunggu scheduler). */
    public function dispatch()
    {
        $result = $this->notifications->dispatchPending(50);
        $this->audit()->record('notification.dispatch', 'notifications', null, null, $result, 'Kirim antrian manual');

        if ($result['sent'] + $result['failed'] === 0) {
            return back()->with('info', 'Tidak ada pesan di antrian.');
        }

        return back()->with(
            $result['failed'] > 0 ? 'warning' : 'success',
            "Antrian diproses: {$result['sent']} terkirim, {$result['failed']} gagal."
        );
    }

    public function resend(NotificationLog $notification)
    {
        if (! $notification->canResend()) {
            return back()->with('warning', 'Pesan ini sudah terkirim atau sedang diproses.');
        }

        $this->audit()->record('notification.resend', 'notifications', $notification, null, null, $notification->recipient, ['type' => $notification->type, 'previous_status' => $notification->status]);
        $sent = $this->notifications->send($notification);

        return $sent
            ? back()->with('success', 'Pesan berhasil dikirim ke '.$notification->recipient.'.')
            : back()->with('error', 'Pesan gagal dikirim: '.($notification->fresh()->last_error ?? 'sedang diproses.'));
    }

    public function test(SendTestNotificationRequest $request)
    {
        $log = $this->notifications->queue(
            $request->input('channel'),
            'test',
            $request->recipient(),
            $request->input('message'),
            ['created_by' => $request->user()?->id, 'recipient_name' => 'Uji coba'],
        );

        $this->audit()->record('notification.test', 'notifications', $log, null, null, $log->recipient, ['channel' => $log->channel]);

        return $this->notifications->send($log)
            ? back()->with('success', 'Pesan uji terkirim lewat driver "'.$log->fresh()->driver.'".')
            : back()->withInput()->with('error', 'Pesan uji gagal: '.$log->fresh()->last_error);
    }

    /** Kirim pengingat WhatsApp untuk satu billing (langsung, tanpa antrian). */
    public function remind(Request $request, Billing $billing, BillingNotifier $notifier)
    {
        try {
            $log = $notifier->manualReminder($billing, $request->user()?->id);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return $this->notifications->send($log)
            ? back()->with('success', 'Pengingat WhatsApp terkirim ke '.$log->recipient.'.')
            : back()->with('error', 'Pengingat gagal dikirim: '.$log->fresh()->last_error);
    }

    private function audit(): \App\Services\Audit\AuditLogger
    {
        return app(\App\Services\Audit\AuditLogger::class);
    }
}
