<?php

namespace App\Http\Controllers;

use App\Services\Live\LiveSummaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Angka "perlu perhatian" untuk badge menu & toast (dipanggil berkala oleh assets/js/live.js). */
class LiveController extends Controller
{
    public function summary(Request $request, LiveSummaryService $live): JsonResponse
    {
        return response()->json([
            'server_time' => now()->toIso8601String(),
            'items' => $live->for($request->user()),
        ])->header('Cache-Control', 'no-store');
    }
}
