<?php

namespace App\Http\Controllers;

use App\Models\NetworkAction;
use App\Models\NetworkRouter;
use App\Services\Network\NetworkActionService;
use App\Services\Network\NetworkQueryService;
use App\Services\Network\RestoreReviewService;
use DomainException;
use Illuminate\Http\Request;

/**
 * Tindakan jaringan (suspend / restore) & Review Restore (Phase 11).
 * Route: lihat = network.view, ajukan = network.actions.request,
 * setujui / batal / ulangi = network.actions.approve.
 */
class NetworkActionController extends Controller
{
    public function __construct(
        private NetworkActionService $actions,
        private NetworkQueryService $query,
        private RestoreReviewService $restore,
    ) {}

    public function index(Request $request)
    {
        $filters = $request->validate(NetworkQueryService::actionRules());

        return view('network.actions.index', [
            'actions' => $this->query->actions($filters),
            'routers' => NetworkRouter::withTrashed()->orderBy('name')->get(['id', 'name']),
            'pendingCount' => NetworkAction::where('status', NetworkAction::STATUS_PENDING_APPROVAL)->count(),
        ]);
    }

    public function show(NetworkAction $action)
    {
        return view('network.actions.show', [
            'action' => $action->load(['service.customer' => fn ($q) => $q->withTrashed(), 'router', 'requester', 'approver', 'logs']),
        ]);
    }

    public function approve(NetworkAction $action)
    {
        return $this->attempt(fn () => $this->actions->approve($action), 'Tindakan disetujui dan masuk antrian.');
    }

    public function cancel(Request $request, NetworkAction $action)
    {
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        return $this->attempt(fn () => $this->actions->cancel($action, null, $reason), 'Tindakan dibatalkan.');
    }

    public function retry(NetworkAction $action)
    {
        return $this->attempt(fn () => $this->actions->retry($action), 'Tindakan diulang sebagai tindakan baru.');
    }

    public function restoreReview()
    {
        return view('network.restore-review', [
            'candidates' => $this->restore->candidates(),
            'suspendAfterDays' => $this->restore->suspendAfterDays(),
        ]);
    }

    public function processRestore(Request $request)
    {
        $data = $request->validate([
            'service_ids' => ['required', 'array', 'min:1'],
            'service_ids.*' => ['integer'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $result = $this->restore->process($data['service_ids'], $data['reason'] ?? null);

        $parts = [];
        if ($result['network'] > 0) {
            $parts[] = "{$result['network']} restore diajukan ke router (status aktif setelah terverifikasi)";
        }
        if ($result['direct'] > 0) {
            $parts[] = "{$result['direct']} layanan belum dipetakan PPPoE diaktifkan di Billing saja";
        }

        $redirect = redirect()->route('network.restore-review');

        if ($parts !== []) {
            $redirect->with('success', implode('; ', $parts).'.');
        }

        if ($result['skipped'] !== []) {
            $redirect->with('error', 'Dilewati: '.implode(' ', $result['skipped']));
        }

        return $redirect;
    }

    private function attempt(callable $callback, string $success)
    {
        try {
            $action = $callback();
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $message = $success;
        if ($action instanceof NetworkAction && in_array($action->status, [NetworkAction::STATUS_SUCCEEDED, NetworkAction::STATUS_FAILED], true)) {
            $message = 'Hasil: '.$action->statusLabel().($action->error ? ' — '.$action->error : '').'.';
        }

        return $action instanceof NetworkAction
            ? redirect()->route('network.actions.show', $action)->with($action->status === NetworkAction::STATUS_FAILED ? 'error' : 'success', $message)
            : back()->with('success', $message);
    }
}
