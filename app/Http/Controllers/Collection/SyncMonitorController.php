<?php

namespace App\Http\Controllers\Collection;

use App\Http\Controllers\Api\V1\CollectionSyncController;
use App\Http\Controllers\Controller;
use App\Models\CollectionSyncItem;
use App\Services\Collection\FieldService;
use App\Services\Collection\OfflineSyncService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Admin / Finance: status sinkronisasi PWA tiap petugas & daftar konflik yang perlu diperiksa. */
class SyncMonitorController extends Controller
{
    public function __construct(private OfflineSyncService $sync) {}

    public function index(Request $request): View
    {
        $state = in_array($request->query('status'), ['open', 'resolved', 'all'], true) ? $request->query('status') : 'open';

        return view('collection.sync.index', [
            'board' => $this->sync->statusBoard(),
            'state' => $state,
            'conflicts' => CollectionSyncController::conflictQuery($state, $request->query('petugas'))->paginate(25)->withQueryString(),
            'openCount' => CollectionSyncItem::openConflicts()->count(),
        ]);
    }

    public function resolve(Request $request, CollectionSyncItem $item): RedirectResponse
    {
        $data = $request->validate(CollectionSyncController::resolveRules(), CollectionSyncController::resolveMessages());

        try {
            $this->sync->resolve($item, $request->user(), $data['resolution'], $data['resolution_note']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Konflik #'.$item->id.' ditandai sudah diperiksa.');
    }

    /** Foto bukti yang dikirim bersama transaksi konflik (disk privat). */
    public function proof(CollectionSyncItem $item): StreamedResponse
    {
        abort_if(blank($item->proof_path) || ! Storage::disk(FieldService::PROOF_DISK)->exists($item->proof_path), 404);

        return Storage::disk(FieldService::PROOF_DISK)->response($item->proof_path);
    }
}
