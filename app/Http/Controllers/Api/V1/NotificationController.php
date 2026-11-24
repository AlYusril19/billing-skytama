<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationLogResource;
use App\Models\NotificationLog;
use App\Services\Billing\BillingQueryService;
use App\Services\Notification\BillingNotifier;
use App\Services\Notification\NotificationQueryService;
use App\Services\Notification\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class NotificationController extends Controller
{
    public function __construct(
        private NotificationService $notifications,
        private NotificationQueryService $query,
    ) {}

    /** GET /api/v1/notifications */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(NotificationLog::STATUSES))],
            'channel' => ['nullable', Rule::in(array_keys(NotificationLog::CHANNELS))],
            'type' => ['nullable', Rule::in(array_keys(NotificationLog::TYPES))],
            'search' => ['nullable', 'string', 'max:100'],
            'billing_id' => ['nullable', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        return NotificationLogResource::collection($this->query->filter($filters))
            ->additional(['meta' => ['status_counts' => $this->query->statusCounts()]]);
    }

    /** POST /api/v1/notifications/{notification}/resend — kirim sekarang */
    public function resend(NotificationLog $notification)
    {
        if (! $notification->canResend()) {
            return response()->json(['message' => 'Pesan ini sudah terkirim atau sedang diproses.'], 409);
        }

        app(\App\Services\Audit\AuditLogger::class)->record('notification.resend', 'notifications', $notification, null, null, $notification->recipient, ['type' => $notification->type, 'previous_status' => $notification->status]);
        $sent = $this->notifications->send($notification);

        return response()->json([
            'message' => $sent ? 'Pesan terkirim.' : 'Pesan gagal dikirim.',
            'data' => new NotificationLogResource($notification->fresh()),
        ], $sent ? 200 : 502);
    }

    /** POST /api/v1/billings/{billing}/remind — pengingat WhatsApp manual */
    public function remind(Request $request, string $billing, BillingQueryService $billings, BillingNotifier $notifier)
    {
        $billing = $billings->findByIdentifier($billing);

        try {
            $log = $notifier->manualReminder($billing, $request->user()?->id);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $sent = $this->notifications->send($log);

        return response()->json([
            'message' => $sent ? 'Pengingat terkirim.' : 'Pengingat gagal dikirim.',
            'data' => new NotificationLogResource($log->fresh()),
        ], $sent ? 201 : 502);
    }
}
