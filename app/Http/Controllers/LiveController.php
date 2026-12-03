<?php

namespace App\Http\Controllers;

use App\Services\Chat\ChatService;
use App\Services\Live\LiveSummaryService;
use App\Services\NotificationCenter\InboxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Angka "perlu perhatian" untuk badge menu & toast (dipanggil berkala oleh assets/js/live.js).
 * `inbox` = jumlah notifikasi belum dibaca milik user (lonceng header, fallback polling
 * Notification Center — berjalan tanpa WebSocket). `chat` = pesan privat belum dibaca
 * (ikon Pesan di header).
 */
class LiveController extends Controller
{
    public function summary(Request $request, LiveSummaryService $live, InboxService $inbox, ChatService $chat): JsonResponse
    {
        return response()->json([
            'server_time' => now()->toIso8601String(),
            'items' => $live->for($request->user()),
            'inbox' => $inbox->pollPayload($request->user()),
            'chat' => $chat->pollPayload($request->user()),
        ])->header('Cache-Control', 'no-store');
    }
}
