<?php

namespace App\Http\Controllers\Collection;

use App\Http\Controllers\Controller;
use App\Models\Collector;
use App\Services\Collection\LocationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Peta Petugas: lokasi saat bertugas & geotag kunjungan (izin collection.location, diaudit). */
class LocationMapController extends Controller
{
    public function __construct(private LocationService $locations) {}

    public function index(Request $request): View
    {
        return view('collection.locations.index', [
            'date' => $request->filled('tanggal') ? Carbon::parse($request->query('tanggal'))->toDateString() : today()->toDateString(),
            'userId' => $request->integer('petugas') ?: null,
            'collectors' => Collector::with('user:id,name')->get()->sortBy(fn ($c) => $c->user?->name, SORT_NATURAL | SORT_FLAG_CASE),
            'interval' => (int) config('services.collection.location_interval_minutes', 10),
            'retention' => (int) config('services.collection.location_retention_days', 90),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $request->validate(['tanggal' => ['nullable', 'date'], 'petugas' => ['nullable', 'integer']]);
        $date = $request->filled('tanggal') ? Carbon::parse($request->query('tanggal')) : today();

        return response()->json(['data' => $this->locations->map($date, $request->integer('petugas') ?: null, $request->user(), ! $request->boolean('refresh'))])
            ->header('Cache-Control', 'no-store, private');
    }
}
