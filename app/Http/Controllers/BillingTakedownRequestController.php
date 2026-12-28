<?php

namespace App\Http\Controllers;

use App\Models\BillingTakedownRequest;
use App\Services\Billing\BillingTakedownRequestService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Daftar & keputusan pengajuan take down tagihan. Pengajuannya sendiri lewat BillingCorrectionController. */
class BillingTakedownRequestController extends Controller
{
    public function __construct(private BillingTakedownRequestService $takedowns) {}

    public function index(Request $request): View
    {
        $status = $request->validate(['status' => ['nullable', 'in:pending,approved,rejected,all']])['status'] ?? 'pending';
        $canApprove = BillingTakedownRequestService::canApprove($request->user());
        // Operator hanya melihat pengajuannya sendiri.
        $visible = fn () => BillingTakedownRequest::query()->when(! $canApprove, fn ($q) => $q->where('requested_by', $request->user()->id));

        $requests = $visible()
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->with(['billing', 'customer:id,name,alias,deleted_at', 'requester:id,name', 'decider:id,name'])
            ->latest('id')->paginate(25)->withQueryString();

        return view('billing-takedowns.index', [
            'requests' => $requests,
            'plans' => $requests->getCollection()->where('status', BillingTakedownRequest::STATUS_PENDING)
                ->mapWithKeys(fn (BillingTakedownRequest $r) => [$r->id => $this->plan($r)]),
            'status' => $status,
            'counts' => $visible()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'canApprove' => $canApprove,
        ]);
    }

    public function approve(Request $request, BillingTakedownRequest $takedown): RedirectResponse
    {
        $data = $request->validate(['expected_after' => ['required', 'numeric'], 'decision_note' => ['nullable', 'string', 'max:500']]);

        try {
            $this->takedowns->approve($takedown, $request->user(), (float) $data['expected_after'], $data['decision_note'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $takedown->action === 'cancel'
            ? "Tagihan {$takedown->invoice_number} dibatalkan."
            : "Layanan dibetulkan dan tagihan {$takedown->invoice_number} diterbitkan ulang. Bila paketnya berubah, sesuaikan juga profile PPPoE di router.");
    }

    public function reject(Request $request, BillingTakedownRequest $takedown): RedirectResponse
    {
        $data = $request->validate(['decision_note' => ['required', 'string', 'min:3', 'max:500']], ['decision_note.required' => 'Alasan penolakan wajib diisi.']);

        try {
            $this->takedowns->reject($takedown, $request->user(), $data['decision_note']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Pengajuan take down {$takedown->invoice_number} ditolak.");
    }

    /** Dampak dihitung saat halaman dibuka, jadi mengikuti data terbaru. */
    private function plan(BillingTakedownRequest $request): array
    {
        try {
            return $this->takedowns->preview($request->billing, $request->payload) + ['block' => null];
        } catch (DomainException|ValidationException $e) {
            return ['items' => [], 'block' => $e->getMessage()];
        }
    }
}
