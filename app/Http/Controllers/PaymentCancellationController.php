<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\PaymentCancellation;
use App\Services\Payment\PaymentCancellationService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pembatalan pembayaran salah input: admin mengajukan dari detail tagihan, superadmin / owner menyetujui.
 * Lihat App\Services\Payment\PaymentCancellationService.
 */
class PaymentCancellationController extends Controller
{
    public function __construct(private PaymentCancellationService $cancellations) {}

    public function index(Request $request): View
    {
        $status = $request->validate(['status' => ['nullable', 'in:pending,approved,rejected,all']])['status'] ?? 'pending';

        $requests = PaymentCancellation::query()
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->with(['customer:id,name', 'requester:id,name', 'decider:id,name'])
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('payment-cancellations.index', [
            'requests' => $requests,
            'status' => $status,
            'counts' => PaymentCancellation::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'canApprove' => PaymentCancellationService::canApprove($request->user()),
        ]);
    }

    public function create(Request $request, Payment $payment): View
    {
        $payment->loadMissing(['billing', 'creator:id,name', 'verifier:id,name']);

        return view('payment-cancellations.create', [
            'payment' => $payment,
            'block' => $this->cancellations->blockReason($payment),
            'pending' => $this->cancellations->pendingFor($payment),
            'canApprove' => PaymentCancellationService::canApprove($request->user()),
        ]);
    }

    public function store(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate(PaymentCancellationService::requestRules(), PaymentCancellationService::requestMessages());
        $billingId = $payment->billing_id;

        try {
            $cancellation = $this->cancellations->request($payment, $data['reason'], $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('billings.show', $billingId)->with('success', $cancellation->status === PaymentCancellation::STATUS_APPROVED
            ? 'Pembayaran dibatalkan. Status tagihan sudah diperbarui.'
            : 'Pembatalan pembayaran diajukan dan menunggu persetujuan superadmin / owner.');
    }

    public function approve(Request $request, PaymentCancellation $cancellation): RedirectResponse
    {
        $data = $request->validate(PaymentCancellationService::decisionRules());

        try {
            $this->cancellations->approve($cancellation, $request->user(), $data['decision_note'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pembayaran '.$cancellation->invoice_number.' dibatalkan.');
    }

    public function reject(Request $request, PaymentCancellation $cancellation): RedirectResponse
    {
        $data = $request->validate(PaymentCancellationService::decisionRules(true), ['decision_note.required' => 'Alasan penolakan wajib diisi.']);

        try {
            $this->cancellations->reject($cancellation, $request->user(), $data['decision_note']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pembatalan pembayaran '.$cancellation->invoice_number.' ditolak.');
    }
}
