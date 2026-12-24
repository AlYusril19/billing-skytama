<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Billing;
use App\Models\Comment;
use App\Models\CompanyBankAccount;
use App\Models\CustomerService;
use App\Models\MitraPaymentConfirmation;
use App\Models\Payment;
use App\Services\Discussion\CommentService;
use App\Services\Mitra\MitraPaymentConfirmationService;
use App\Support\Banks;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Portal mitra via API (token Gudang akun ber-role "mitra"): dashboard, detail invoice,
 * konfirmasi pembayaran manual + bukti, diskusi tagihan. Ditambah endpoint staf untuk
 * memutuskan konfirmasi (payments.create) dan diskusi invoice mitra.
 */
class MitraPortalController extends Controller
{
    public function __construct(
        private MitraPaymentConfirmationService $confirmations,
        private CommentService $comments,
        private MitraController $presenter,
    ) {}

    // ── Akun mitra ─────────────────────────────────────────────────────

    /** GET /mitra/me/dashboard */
    public function dashboard(Request $request): JsonResponse
    {
        $service = $this->mitraService($request);
        $unpaid = Billing::query()->where('customer_service_id', $service->id)->where('status', Billing::STATUS_UNPAID)
            ->withSum('payments', 'amount')->with('billingPeriod')->orderBy('due_date')->orderBy('id')->get();
        $pendingIds = MitraPaymentConfirmation::query()->where('customer_service_id', $service->id)
            ->where('status', MitraPaymentConfirmation::STATUS_PENDING)->pluck('billing_id')->all();

        return response()->json(['data' => [
            'mitra' => ['code' => $service->customer?->customer_code, 'name' => $service->customer?->name, 'status' => $service->status],
            'bandwidth' => $service->bandwidthLabel(),
            'connection' => ['state' => $service->connection?->ipMonitorState() ?? 'not_monitored', 'ip_address' => $service->connection?->ip_address],
            'unpaid' => [
                'count' => $unpaid->count(),
                'outstanding' => (float) $unpaid->sum(fn (Billing $b) => $b->outstandingAmount()),
                'overdue_count' => $unpaid->filter->isOverdue()->count(),
                'next_due_date' => $unpaid->first()?->due_date?->toDateString(),
                'invoices' => $unpaid->map(fn (Billing $b) => [
                    'id' => $b->id, 'invoice_number' => $b->invoice_number, 'period' => $b->period_start?->format('Y-m'),
                    'due_date' => $b->due_date?->toDateString(), 'overdue' => $b->isOverdue(),
                    'total_amount' => (float) $b->total_amount, 'outstanding' => $b->outstandingAmount(),
                    'confirmation_pending' => in_array($b->id, $pendingIds, true),
                ])->values(),
            ],
            'cashback' => [
                'pending_total' => (float) $service->revenueShares()->where('status', 'pending')->sum('amount'),
                'paid_this_year' => (float) $service->revenueShares()->where('status', 'paid')->whereYear('paid_at', now()->year)->sum('amount'),
            ],
            'bank_accounts' => $this->bankAccounts(),
            'recent_confirmations' => MitraPaymentConfirmation::query()->where('customer_service_id', $service->id)
                ->with(['billing', 'destinationAccount'])->latest('id')->limit(5)->get()
                ->map(fn ($c) => $this->presentConfirmation($c, false))->values(),
            'recent_comments' => Comment::query()->where('commentable_type', (new Billing)->getMorphClass())
                ->whereIn('commentable_id', Billing::where('customer_service_id', $service->id)->select('id'))
                ->with(['user:id,name', 'commentable'])->latest('id')->limit(5)->get()
                ->map(fn (Comment $c) => $this->presentComment($c) + ['invoice_number' => $c->commentable?->invoice_number, 'billing_id' => $c->commentable_id])->values(),
        ]]);
    }

    /** GET /mitra/me/bank-accounts — rekening tujuan + daftar kode bank asal. */
    public function banks(Request $request): JsonResponse
    {
        $this->mitraService($request);

        return response()->json(['data' => [
            'bank_accounts' => $this->bankAccounts(),
            'sender_banks' => collect(Banks::options())->map(fn ($name, $code) => ['code' => $code, 'name' => $name])->values(),
            'destination_required' => CompanyBankAccount::hasActive(),
        ]]);
    }

    /** GET /mitra/me/invoices/{billing} */
    public function invoice(Request $request, Billing $billing): JsonResponse
    {
        $this->own($request, $billing);

        return response()->json(['data' => $this->presentDetail($billing)]);
    }

    /** POST /mitra/me/invoices/{billing}/payment-confirmations (multipart, field proof) */
    public function storeConfirmation(Request $request, Billing $billing): JsonResponse
    {
        $service = $this->own($request, $billing);
        $data = $request->validate(MitraPaymentConfirmationService::rules(), MitraPaymentConfirmationService::messages());

        return $this->guard(fn () => response()->json(['data' => $this->presentConfirmation(
            $this->confirmations->submit($request->user(), $service, $billing, $data, $request->file('proof'))->load(['billing', 'destinationAccount']), false
        )], 201));
    }

    /** POST /mitra/me/payment-confirmations/{confirmation}/cancel */
    public function cancelConfirmation(Request $request, MitraPaymentConfirmation $confirmation): JsonResponse
    {
        $service = $this->mitraService($request);

        return $this->guard(fn () => response()->json(['data' => $this->presentConfirmation(
            $this->confirmations->cancel($request->user(), $service, $confirmation)->load(['billing', 'destinationAccount']), false
        )]));
    }

    /** GET /mitra/me/payment-confirmations/{confirmation}/proof */
    public function myProof(Request $request, MitraPaymentConfirmation $confirmation)
    {
        $service = $this->mitraService($request);
        abort_unless($confirmation->customer_service_id === $service->id, 404);

        return $this->confirmations->proofResponse($confirmation);
    }

    /** POST /mitra/me/invoices/{billing}/comments {body} */
    public function storeMyComment(Request $request, Billing $billing): JsonResponse
    {
        $this->own($request, $billing);

        return $this->postComment($request, $billing);
    }

    // ── Staf ───────────────────────────────────────────────────────────

    /** GET /mitras/payment-confirmations?status= (mitras.view) */
    public function index(Request $request): JsonResponse
    {
        $status = $request->validate(['status' => ['nullable', 'in:pending,approved,rejected,cancelled,voided']])['status'] ?? 'pending';
        $rows = MitraPaymentConfirmation::query()->where('status', $status)
            ->with(['billing', 'customerService.customer', 'destinationAccount', 'submitter', 'decider'])
            ->latest('id')->paginate(30);

        return response()->json([
            'data' => collect($rows->items())->map(fn ($c) => $this->presentConfirmation($c, true))->values(),
            'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()],
        ]);
    }

    public function proof(MitraPaymentConfirmation $confirmation)
    {
        return $this->confirmations->proofResponse($confirmation);
    }

    public function approve(Request $request, MitraPaymentConfirmation $confirmation): JsonResponse
    {
        abort_unless($request->user() !== null, 403, 'Butuh token pengguna (Bearer), bukan API key.');
        $data = $request->validate(MitraPaymentConfirmationService::decisionRules());

        return $this->guard(fn () => response()->json(['data' => $this->presentConfirmation(
            $this->confirmations->approve($request->user(), $confirmation, $data['decision_note'] ?? null)->load(['billing', 'customerService.customer', 'destinationAccount']), true
        )]));
    }

    public function reject(Request $request, MitraPaymentConfirmation $confirmation): JsonResponse
    {
        abort_unless($request->user() !== null, 403, 'Butuh token pengguna (Bearer), bukan API key.');
        $data = $request->validate(MitraPaymentConfirmationService::decisionRules(true));

        return $this->guard(fn () => response()->json(['data' => $this->presentConfirmation(
            $this->confirmations->reject($request->user(), $confirmation, $data['decision_note'])->load(['billing', 'customerService.customer', 'destinationAccount']), true
        )]));
    }

    /** GET /mitras/{service}/invoices/{billing}/comments (mitras.view) */
    public function comments(CustomerService $service, Billing $billing): JsonResponse
    {
        abort_unless($service->isMitra() && $billing->customer_service_id === $service->id, 404);

        return response()->json(['data' => $this->comments->thread($billing)->map(fn ($c) => $this->presentComment($c))->values()]);
    }

    /** POST /mitras/{service}/invoices/{billing}/comments {body} (mitras.view + billings.view) */
    public function storeComment(Request $request, CustomerService $service, Billing $billing): JsonResponse
    {
        abort_unless($service->isMitra() && $billing->customer_service_id === $service->id, 404);
        abort_unless($request->user() !== null, 403, 'Butuh token pengguna (Bearer), bukan API key.');

        return $this->postComment($request, $billing);
    }

    // ── Helpers ────────────────────────────────────────────────────────

    private function postComment(Request $request, Billing $billing): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:'.Comment::MAX_LENGTH]]);

        try {
            $comment = $this->comments->post($request->user(), $billing, $data['body']);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        return response()->json(['data' => $this->presentComment($comment)], 201);
    }

    private function mitraService(Request $request): CustomerService
    {
        $user = $request->user();
        abort_unless($user?->isMitraAccount(), 403, 'Endpoint ini khusus akun mitra (role Gudang "mitra").');
        $service = \App\Http\Controllers\MitraPortalController::serviceFor($user);
        abort_unless($service !== null, 404, 'Akun mitra belum ditautkan ke data mitra di Billing. Hubungi admin.');

        return $service;
    }

    private function own(Request $request, Billing $billing): CustomerService
    {
        $service = $this->mitraService($request);
        abort_unless($billing->customer_service_id === $service->id, 404);

        return $service;
    }

    private function guard(\Closure $fn): JsonResponse
    {
        try {
            return $fn();
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function bankAccounts(): array
    {
        return CompanyBankAccount::query()->active()->ordered()->get()->map(fn (CompanyBankAccount $a) => [
            'id' => $a->id, 'bank' => $a->bankLabel(), 'account_number' => $a->account_number,
            'account_name' => $a->account_name, 'label' => $a->label,
        ])->values()->all();
    }

    /** @return array<string, mixed> */
    private function presentDetail(Billing $billing): array
    {
        $billing->load(['billingPeriod', 'payments.destinationAccount'])->loadSum('payments', 'amount');

        return $this->presenter->presentInvoice($billing) + [
            'overdue' => $billing->isOverdue(),
            'payments' => $billing->payments->map(fn (Payment $p) => [
                'id' => $p->id, 'payment_date' => $p->payment_date?->toDateString(), 'amount' => (float) $p->amount,
                'method' => $p->payment_method, 'method_label' => $p->methodLabel(), 'reference_number' => $p->reference_number,
                'sender_bank' => $p->sender_bank, 'sender_bank_label' => $p->bankLabel(),
                'sender_account_number' => $p->sender_account_number, 'sender_account_name' => $p->sender_account_name,
                'transfer_date' => $p->transfer_date?->toDateString(),
                'destination_account' => $p->destinationAccount ? [
                    'id' => $p->destinationAccount->id, 'bank' => $p->destinationAccount->bankLabel(),
                    'account_number' => $p->destinationAccount->account_number, 'account_name' => $p->destinationAccount->account_name,
                ] : null,
            ])->values(),
            'payment_confirmations' => $this->confirmations->forBilling($billing)->map(fn ($c) => $this->presentConfirmation($c, false))->values(),
            'comments' => $this->comments->thread($billing)->map(fn ($c) => $this->presentComment($c))->values(),
        ];
    }

    /** @return array<string, mixed> */
    private function presentConfirmation(MitraPaymentConfirmation $c, bool $staff): array
    {
        return [
            'id' => $c->id,
            'billing_id' => $c->billing_id,
            'invoice_number' => $c->billing?->invoice_number,
            'amount' => (float) $c->amount,
            'transfer_date' => $c->transfer_date?->toDateString(),
            'sender_bank' => $c->sender_bank,
            'sender_bank_name' => $c->sender_bank_name,
            'sender_bank_label' => Banks::label($c->sender_bank, $c->sender_bank_name),
            'sender_account_number' => $c->sender_account_number,
            'sender_account_name' => $c->sender_account_name,
            'destination_account' => $c->destinationAccount ? [
                'id' => $c->destinationAccount->id, 'bank' => $c->destinationAccount->bankLabel(),
                'account_number' => $c->destinationAccount->account_number, 'account_name' => $c->destinationAccount->account_name,
            ] : null,
            'reference_number' => $c->reference_number,
            'notes' => $c->notes,
            'proof_url' => $staff ? route('api.v1.mitras.confirmations.proof', $c) : route('api.v1.mitra.confirmations.proof', $c),
            'status' => $c->status,
            'status_label' => $c->statusLabel(),
            'decision_note' => $c->decision_note,
            'decided_at' => $c->decided_at?->toDateTimeString(),
            'payment_id' => $c->payment_id,
            'created_at' => $c->created_at?->toDateTimeString(),
        ] + ($staff ? [
            'mitra' => ['service_id' => $c->customer_service_id, 'name' => $c->customerService?->customer?->name],
            'outstanding' => $c->billing?->outstandingAmount(),
            'submitted_by' => $c->submitter?->name,
            'decided_by' => $c->decider?->name,
        ] : []);
    }

    /** @return array<string, mixed> */
    private function presentComment(Comment $c): array
    {
        return [
            'id' => $c->id,
            'user' => ['id' => $c->user_id, 'name' => $c->user?->name],
            'body' => $c->trashed() ? null : $c->body,
            'deleted' => $c->trashed(),
            'created_at' => $c->created_at?->toDateTimeString(),
        ];
    }
}
