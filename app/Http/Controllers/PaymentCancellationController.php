<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\PaymentCancellation;
use App\Models\User;
use App\Services\Payment\CancellationPlan;
use App\Services\Payment\PaymentCancellationService;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pembatalan transaksi salah catat: pelanggan biasa langsung dibatalkan admin, transaksi mitra disetujui superadmin / owner.
 * Lihat App\Services\Payment\PaymentCancellationService.
 */
class PaymentCancellationController extends Controller
{
    /** Bagian URL per jenis; pembayaran tagihan memakai route payments.cancel. */
    public const SLUGS = [
        'kasir' => PaymentCancellation::KIND_CASHIER,
        'deposit' => PaymentCancellation::KIND_DEPOSIT,
        'refund' => PaymentCancellation::KIND_REFUND,
        'refund-layanan' => PaymentCancellation::KIND_SERVICE_REFUND,
        'revenue-share' => PaymentCancellation::KIND_REVENUE_SHARE,
    ];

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
            // Dampak dihitung saat halaman dibuka, jadi mengikuti pemakaian saldo terbaru.
            'plans' => $requests->getCollection()->where('status', PaymentCancellation::STATUS_PENDING)
                ->mapWithKeys(fn (PaymentCancellation $c) => [$c->id => ($subject = $c->subject()) ? CancellationPlan::for($subject) : null]),
            'status' => $status,
            'counts' => PaymentCancellation::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            // Permintaan menunggu yang boleh diputuskan user ini.
            'decidable' => $requests->getCollection()->where('status', PaymentCancellation::STATUS_PENDING)
                ->filter(fn (PaymentCancellation $c) => PaymentCancellationService::canDecide($request->user(), $c->kind, $c->customer_id))->modelKeys(),
        ]);
    }

    public function create(Request $request, Payment $payment): View
    {
        return $this->form($request, $payment, route('payments.cancel.store', $payment));
    }

    public function store(Request $request, Payment $payment): RedirectResponse
    {
        return $this->submit($request, $payment);
    }

    public function createFor(Request $request, string $jenis, int $id): View
    {
        return $this->form($request, $this->transaction($jenis, $id), route('cancellations.store', [$jenis, $id]));
    }

    public function storeFor(Request $request, string $jenis, int $id): RedirectResponse
    {
        return $this->submit($request, $this->transaction($jenis, $id));
    }

    public function approve(Request $request, PaymentCancellation $cancellation): RedirectResponse
    {
        $this->authorizeDecision($request, $cancellation);
        $data = $request->validate(PaymentCancellationService::decisionRules());

        try {
            $this->cancellations->approve($cancellation, $request->user(), $data['decision_note'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $cancellation->kindLabel().' '.$cancellation->invoice_number.' dibatalkan.');
    }

    public function reject(Request $request, PaymentCancellation $cancellation): RedirectResponse
    {
        $this->authorizeDecision($request, $cancellation);
        $data = $request->validate(PaymentCancellationService::decisionRules(true), ['decision_note.required' => 'Alasan penolakan wajib diisi.']);

        try {
            $this->cancellations->reject($cancellation, $request->user(), $data['decision_note']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pembatalan '.$cancellation->kindLabel().' '.$cancellation->invoice_number.' ditolak.');
    }

    private function authorizeDecision(Request $request, PaymentCancellation $cancellation): void
    {
        abort_unless(PaymentCancellationService::canDecide($request->user(), $cancellation->kind, $cancellation->customer_id), 403);
    }

    private function transaction(string $jenis, int $id): Model
    {
        return PaymentCancellation::SUBJECTS[self::SLUGS[$jenis] ?? abort(404)]::query()->findOrFail($id);
    }

    private function form(Request $request, Model $transaction, string $action): View
    {
        $plan = CancellationPlan::for($transaction);

        return view('payment-cancellations.create', [
            'plan' => $plan,
            'action' => $action,
            'backUrl' => $this->backUrl($plan, $request->user()),
            'pending' => $this->cancellations->pendingFor($plan),
            'canApprove' => PaymentCancellationService::canDecide($request->user(), $plan->kind, $plan->customerId()),
        ]);
    }

    private function submit(Request $request, Model $transaction): RedirectResponse
    {
        $data = $request->validate(PaymentCancellationService::requestRules(), PaymentCancellationService::requestMessages());
        // Pembayaran dari kwitansi kasir atau kelebihan bayar tetap kembali ke tagihan tempat tombolnya diklik.
        $backUrl = $transaction instanceof Payment
            ? route('billings.show', $transaction->billing_id)
            : $this->backUrl(CancellationPlan::for($transaction), $request->user());

        try {
            $cancellation = $this->cancellations->request($transaction, $data['reason'], $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->to($backUrl)->with('success', $cancellation->status === PaymentCancellation::STATUS_APPROVED
            ? $cancellation->kindLabel().' '.$cancellation->invoice_number.' dibatalkan. Saldo dan status tagihan sudah diperbarui.'
            : 'Pembatalan '.$cancellation->kindLabel().' '.$cancellation->invoice_number.' diajukan dan menunggu persetujuan superadmin / owner.');
    }

    /** Halaman asal yang masih ada setelah transaksinya batal. */
    private function backUrl(CancellationPlan $plan, User $user): string
    {
        [$url, $permission] = match ($plan->kind) {
            PaymentCancellation::KIND_PAYMENT => [route('billings.show', $plan->subject->billing_id), 'billings.view'],
            PaymentCancellation::KIND_CASHIER => [route('cashier.report', ['tanggal' => $plan->date()]), 'cashier.report'],
            PaymentCancellation::KIND_DEPOSIT => [route('customers.deposits', $plan->subject->customer_id), 'deposits.view'],
            PaymentCancellation::KIND_REFUND => [route('deposits.show', $plan->subject->customer_deposit_id), 'deposits.view'],
            PaymentCancellation::KIND_SERVICE_REFUND => [route('refunds.index'), 'deposits.view'],
            default => [route('revenue-shares.show', $plan->subject), 'revenue-shares.view'],
        };

        return $user->can($permission) ? $url : route('payment-cancellations.index');
    }
}
