<?php

namespace App\Http\Controllers;

use App\Services\NotificationCenter\InboxService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Notification Center: kotak masuk notifikasi in-app milik user yang login.
 * Tidak memakai permission khusus — setiap user hanya bisa melihat & mengubah notifikasinya
 * sendiri (dicari lewat $user->inboxNotifications(), id milik user lain → 404).
 */
class NotificationCenterController extends Controller
{
    public function __construct(private InboxService $inbox) {}

    public function index(Request $request): View
    {
        $filters = $request->validate(InboxService::filterRules());
        $filters['tab'] ??= 'all';
        $user = $request->user();

        return view('notifications.center', [
            'filters' => $filters,
            'notifications' => $this->inbox->paginate($user, $filters),
            'tabs' => InboxService::TABS,
            'counts' => $this->inbox->tabCounts($user),
            'summary' => $this->inbox->summary($user),
            'senders' => $this->inbox->senders($user),
        ]);
    }

    /** Isi dropdown lonceng (HTML parsial, dimuat saat lonceng dibuka). */
    public function dropdown(Request $request): Response
    {
        $user = $request->user();

        return response()->view('notifications._dropdown', [
            'items' => $this->inbox->latest($user, 8),
            'summary' => $this->inbox->summary($user),
        ])->header('Cache-Control', 'no-store');
    }

    /** Buka objek sumber: tandai dibaca lalu arahkan ke halaman modul asal (tetap dijaga permission modul itu). */
    public function open(Request $request, int $notification): RedirectResponse
    {
        $item = $this->inbox->find($request->user(), $notification);
        $this->inbox->markRead($item);

        return $item->url ? redirect()->to(url($item->url)) : redirect()->route('inbox.index');
    }

    public function read(Request $request, int $notification): RedirectResponse|JsonResponse
    {
        $this->inbox->markRead($this->inbox->find($request->user(), $notification));

        return $this->done($request, 'Notifikasi ditandai sudah dibaca.');
    }

    public function unread(Request $request, int $notification): RedirectResponse|JsonResponse
    {
        $this->inbox->markUnread($this->inbox->find($request->user(), $notification));

        return $this->done($request, 'Notifikasi ditandai belum dibaca.');
    }

    public function readAll(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate(['tab' => ['nullable', 'in:'.implode(',', array_keys(InboxService::TABS))]]);
        $count = $this->inbox->markAllRead($request->user(), $data['tab'] ?? null);

        return $this->done($request, $count > 0 ? "{$count} notifikasi ditandai sudah dibaca." : 'Tidak ada notifikasi yang belum dibaca.');
    }

    public function archive(Request $request, int $notification): RedirectResponse|JsonResponse
    {
        try {
            $this->inbox->archive($this->inbox->find($request->user(), $notification));
        } catch (DomainException $e) {
            return $this->done($request, $e->getMessage(), false);
        }

        return $this->done($request, 'Notifikasi diarsipkan (lihat tab Riwayat).');
    }

    public function restore(Request $request, int $notification): RedirectResponse|JsonResponse
    {
        $this->inbox->restore($this->inbox->find($request->user(), $notification));

        return $this->done($request, 'Notifikasi dikembalikan ke kotak masuk.');
    }

    private function done(Request $request, string $message, bool $ok = true): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'unread' => $this->inbox->unreadCount($request->user()),
            ], $ok ? 200 : 422);
        }

        return back()->with($ok ? 'success' : 'error', $message);
    }
}
