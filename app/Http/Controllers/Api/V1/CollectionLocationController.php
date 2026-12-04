<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Collection\LocationService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Lokasi petugas kolektif (APK): sesi bertugas, titik lokasi berkala, dan Peta Petugas (admin).
 * Dipakai API v1 (Bearer) dan halaman web Peta Petugas (data JSON).
 */
class CollectionLocationController extends Controller
{
    public function __construct(private LocationService $locations) {}

    public function startDuty(Request $request): JsonResponse
    {
        $data = $request->validate(['client_uuid' => ['required', 'uuid'], 'started_at' => ['required', 'date']]);
        $session = $this->locations->startDuty($this->user($request), $data['client_uuid'], CarbonImmutable::parse($data['started_at']));

        return response()->json(['data' => $session->only('client_uuid', 'started_at', 'ended_at')], 201);
    }

    public function endDuty(Request $request): JsonResponse
    {
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'ended_at' => ['required', 'date'],
            'reason' => ['nullable', 'in:manual,logout,auto'],
        ]);
        $session = $this->locations->endDuty($this->user($request), $data['client_uuid'], CarbonImmutable::parse($data['ended_at']), $data['reason'] ?? 'manual');

        return response()->json(['data' => $session->only('client_uuid', 'started_at', 'ended_at', 'end_reason')]);
    }

    /** Unggah titik lokasi (batch, idempotent per client_uuid). Titik di luar sesi bertugas tidak disimpan. */
    public function storePoints(Request $request): JsonResponse
    {
        $data = $request->validate([
            'points' => ['required', 'array', 'min:1', 'max:'.LocationService::MAX_POINTS],
            'points.*.client_uuid' => ['required', 'uuid'],
            'points.*.session_uuid' => ['required', 'uuid'],
            'points.*.latitude' => ['required', 'numeric', 'between:-90,90'],
            'points.*.longitude' => ['required', 'numeric', 'between:-180,180'],
            'points.*.accuracy' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'points.*.recorded_at' => ['required', 'date'],
        ]);

        return response()->json(['data' => $this->locations->storePoints($this->user($request), $data['points'])]);
    }

    /** Peta Petugas (perm collection.location). Setiap akses diaudit. */
    public function map(Request $request): JsonResponse
    {
        $request->validate(['date' => ['nullable', 'date'], 'user_id' => ['nullable', 'integer']]);
        $date = $request->filled('date') ? Carbon::parse($request->query('date')) : today();

        return response()->json(['data' => $this->locations->map($date, $request->integer('user_id') ?: null, $this->user($request))])
            ->header('Cache-Control', 'no-store, private');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_if($user === null, 403, 'Endpoint ini membutuhkan login user, bukan API key.');

        return $user;
    }
}
