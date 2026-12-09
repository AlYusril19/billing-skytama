<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Billing;
use App\Models\CustomerService;
use App\Models\MitraBandwidthChange;
use App\Models\MitraInvoiceTakedown;
use App\Services\CustomerService\DedicatedPricing;
use App\Services\Mitra\MitraService;
use App\Services\Mitra\MitraTakedownService;
use DomainException;
use Illuminate\Http\Request;

/**
 * API mitra reseller. Satu paket sistem untuk semua mitra; invoice dihitung per mitra tiap bulan:
 * harga pokok (penjualan mitra) + biaya admin % + BHP USO % (+ komponen lain) sesuai tarif mitra.
 * Lihat: mitras.view; daftar / ubah / invoice / riwayat bandwidth / ajukan take down: mitras.manage;
 * setujui / tolak take down: mitras.invoices.takedown (superadmin / owner).
 */
class MitraController extends Controller
{
    public function __construct(private MitraService $mitras, private MitraTakedownService $takedownService) {}

    /** POST /mitras/{service}/bandwidth/carry-over — lanjutkan bandwidth & harga terakhir ke bulan berikutnya yang belum ber-invoice */
    public function carryOverBandwidth(CustomerService $service)
    {
        $this->ensure($service);

        return $this->guard(fn () => response()->json(['data' => $this->presentBandwidth($this->mitras->carryOverBandwidth($service))], 201));
    }

    /** POST /mitras/{service}/bandwidth {effective_date, bandwidth_down, bandwidth_up?, price_per_mbps, notes?} — upgrade / ganti harga */
    public function storeBandwidth(Request $request, CustomerService $service)
    {
        $this->ensure($service);
        $data = $request->validate(MitraService::bandwidthRules());

        return $this->guard(fn () => response()->json(['data' => $this->presentBandwidth($this->mitras->addBandwidth($service, $data))], 201));
    }

    /** PUT /mitras/{service}/bandwidth/{change} — perbaiki riwayat (hanya bulan belum ber-invoice) */
    public function updateBandwidth(Request $request, CustomerService $service, MitraBandwidthChange $change)
    {
        $this->ensure($service);
        $data = $request->validate(MitraService::bandwidthRules());

        return $this->guard(fn () => response()->json(['data' => $this->presentBandwidth($this->mitras->updateBandwidth($service, $change, $data))]));
    }

    /** DELETE /mitras/{service}/bandwidth/{change} — hapus riwayat yang salah (hanya bulan belum ber-invoice) */
    public function destroyBandwidth(CustomerService $service, MitraBandwidthChange $change)
    {
        $this->ensure($service);

        return $this->guard(function () use ($service, $change) {
            $this->mitras->deleteBandwidth($service, $change);

            return response()->json(['message' => 'Riwayat bandwidth dihapus.']);
        });
    }

    /** POST /mitras/{service}/invoices/{billing}/take-down {reason} — ajukan take down invoice bulan itu (belum dibayar) */
    public function requestTakedown(Request $request, CustomerService $service, Billing $billing)
    {
        $this->ensure($service);
        abort_unless($billing->customer_service_id === $service->id, 404);
        $this->requireUser($request);
        $data = $request->validate(MitraTakedownService::requestRules());

        return $this->guard(fn () => response()->json(['data' => $this->presentTakedown(
            $this->takedownService->request($billing, $data['reason'], $request->user())
        )], 201));
    }

    /** GET /mitras/take-downs?status= — permintaan take down (bawaan: menunggu) */
    public function takedowns(Request $request)
    {
        $status = $request->validate(['status' => ['nullable', 'in:pending,approved,rejected']])['status'] ?? MitraInvoiceTakedown::STATUS_PENDING;

        return response()->json(['data' => MitraInvoiceTakedown::query()->where('status', $status)
            ->with(['customerService.customer', 'requester', 'decider', 'billingPeriod'])->latest('id')->limit(100)->get()
            ->map(fn ($t) => $this->presentTakedown($t))->values()]);
    }

    /** POST /mitras/take-downs/{takedown}/approve {decision_note?} — invoice bulan itu dibatalkan */
    public function approveTakedown(Request $request, MitraInvoiceTakedown $takedown)
    {
        $this->requireUser($request);
        $data = $request->validate(MitraTakedownService::decisionRules());

        return $this->guard(fn () => response()->json(['data' => $this->presentTakedown(
            $this->takedownService->approve($takedown, $request->user(), $data['decision_note'] ?? null)
        )]));
    }

    /** POST /mitras/take-downs/{takedown}/reject {decision_note?} */
    public function rejectTakedown(Request $request, MitraInvoiceTakedown $takedown)
    {
        $this->requireUser($request);
        $data = $request->validate(MitraTakedownService::decisionRules());

        return $this->guard(fn () => response()->json(['data' => $this->presentTakedown(
            $this->takedownService->reject($takedown, $request->user(), $data['decision_note'] ?? null)
        )]));
    }

    /** Take down dicatat atas nama pengaju / penyetuju: butuh token pengguna (Bearer), bukan API key server. */
    private function requireUser(Request $request): void
    {
        abort_unless($request->user() !== null, 403, 'Take down invoice mitra butuh token pengguna (Bearer), bukan API key.');
    }

    private function guard(\Closure $fn)
    {
        try {
            return $fn();
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** @return array<string, mixed> */
    private function presentBandwidth(MitraBandwidthChange $h): array
    {
        return [
            'id' => $h->id,
            'effective_date' => $h->effective_date->toDateString(),
            'bandwidth_down' => $h->bandwidth_down,
            'bandwidth_up' => $h->bandwidth_up,
            'price_per_mbps' => (float) $h->price_per_mbps,
            'notes' => $h->notes,
        ];
    }

    /** @return array<string, mixed> */
    private function presentTakedown(MitraInvoiceTakedown $t): array
    {
        $t->loadMissing(['customerService.customer', 'requester', 'decider', 'billingPeriod']);

        return [
            'id' => $t->id,
            'mitra_service_id' => $t->customer_service_id,
            'mitra_name' => $t->customerService?->customer?->name,
            'period' => $t->billingPeriod ? sprintf('%04d-%02d', $t->billingPeriod->year, $t->billingPeriod->month) : null,
            'invoice_numbers' => $t->invoice_numbers,
            'total_amount' => (float) $t->total_amount,
            'reason' => $t->reason,
            'status' => $t->status,
            'status_label' => $t->statusLabel(),
            'requested_by' => $t->requester?->name,
            'decided_by' => $t->decider?->name,
            'decided_at' => $t->decided_at?->toDateTimeString(),
            'decision_note' => $t->decision_note,
            'created_at' => $t->created_at?->toDateTimeString(),
        ];
    }

    /** GET /mitras?search=&status=&per_page= */
    public function index(Request $request)
    {
        $filters = $request->validate(MitraService::filterRules());
        $page = $this->mitras->filter($filters);

        return response()->json([
            'data' => collect($page->items())->map(fn (CustomerService $s) => $this->present($s))->values(),
            'meta' => [
                'total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage(),
                'summary' => $this->mitras->summary(),
            ],
        ]);
    }

    /** GET /mitras/{service} (+ invoice terbaru) */
    public function show(CustomerService $service)
    {
        $this->ensure($service);
        $invoices = $this->mitras->invoices($service);

        return response()->json(['data' => $this->present($service->load(['customer', 'connection'])) + [
            'invoices' => collect($invoices->items())->map(fn (Billing $b) => $this->presentInvoice($b))->values(),
        ]]);
    }

    /** POST /mitras {name, pic?, phone?, email?, address?, mitra_user_id?, bandwidth_down, bandwidth_up?, price_per_mbps?, price_components?, cashback_payout_day?, activation_date?, notes?} */
    public function store(Request $request)
    {
        $service = $this->mitras->create($request->validate(MitraService::rules(true)));

        return response()->json(['data' => $this->present($service)], 201);
    }

    /** PUT /mitras/{service} {name, …, bandwidth_down, bandwidth_up?, price_per_mbps?, effective_date?, bandwidth_notes?, price_components?, cashback_payout_day?, status?, notes?} */
    public function update(Request $request, CustomerService $service)
    {
        $this->ensure($service);

        return response()->json(['data' => $this->present($this->mitras->update($service, $request->validate(MitraService::rules(false))))]);
    }

    /**
     * POST /mitras/{service}/invoices/preview {base_price, period?: Y-m, sla_downtime_hours?} — hitung tanpa menyimpan:
     * {internet, pokok, cashback, period, suggested_downtime_hours}. sla_downtime_hours kosong = 0.
     */
    public function preview(Request $request, CustomerService $service)
    {
        $this->ensure($service);
        $rules = MitraService::invoiceRules();
        $data = $request->validate([
            'base_price' => $rules['base_price'],
            'period' => ['nullable', 'date_format:Y-m'],
            'sla_downtime_hours' => $rules['sla_downtime_hours'],
        ]);
        $period = $data['period'] ?? now()->format('Y-m');

        return response()->json(['data' => $this->mitras->preview($service, $data['base_price'], $period, $data['sla_downtime_hours'] ?? 0) + [
            'period' => $period,
            'suggested_downtime_hours' => $this->mitras->suggestedDowntime($service, $period),
        ]]);
    }

    /** POST /mitras/{service}/invoices {period: Y-m, base_price, sla_downtime_hours?, due_date?, notes?} */
    public function invoice(Request $request, CustomerService $service)
    {
        $this->ensure($service);

        try {
            $billing = $this->mitras->invoice($service, $request->validate(MitraService::invoiceRules()));
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $this->presentInvoice($billing)], 201);
    }

    /** PUT /mitras/{service}/invoices/{billing} {base_price, sla_downtime_hours?, due_date?, notes?} — hanya invoice belum dibayar */
    public function reviseInvoice(Request $request, CustomerService $service, Billing $billing)
    {
        $this->ensure($service);
        abort_unless($billing->customer_service_id === $service->id, 404);
        $data = $request->validate(MitraService::reviseRules());

        try {
            $billing = $this->mitras->revise($billing, $data);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $this->presentInvoice($billing)]);
    }

    /**
     * GET /mitra/me — untuk token Gudang akun ber-role "mitra": data mitranya sendiri,
     * invoice terbaru, dan cashback. 403 untuk akun bukan mitra, 404 bila belum ditautkan admin.
     */
    public function me(Request $request)
    {
        $user = $request->user();
        if (! $user?->isMitraAccount()) {
            return response()->json(['message' => 'Endpoint ini khusus akun mitra (role Gudang "mitra").'], 403);
        }

        $service = \App\Http\Controllers\MitraPortalController::serviceFor($user);
        if (! $service) {
            return response()->json(['message' => 'Akun mitra belum ditautkan ke data mitra di Billing. Hubungi admin.'], 404);
        }

        $invoices = $this->mitras->invoices($service);

        return response()->json(['data' => $this->present($service) + [
            'invoices' => collect($invoices->items())->map(fn (Billing $b) => $this->presentInvoice($b))->values(),
            'revenue_shares' => $service->revenueShares()->latest('id')->limit(12)->get()->map(fn ($s) => [
                'number' => $s->number, 'invoice_number' => $s->invoice_number, 'amount' => (float) $s->amount,
                'payout_date' => $s->payout_date?->toDateString(), 'status' => $s->status, 'status_label' => $s->statusLabel(),
                'paid_at' => $s->paid_at?->toDateTimeString(),
            ])->values(),
        ]]);
    }

    private function ensure(CustomerService $service): void
    {
        abort_unless($service->isMitra(), 404);
    }

    /** @return array<string, mixed> */
    private function present(CustomerService $s): array
    {
        $s->loadMissing(['customer', 'connection', 'bandwidthChanges']);
        $components = app(DedicatedPricing::class)->normalize($s->price_components === null ? null : (array) $s->price_components);

        return [
            'id' => $s->id,
            'service_number' => $s->service_number,
            'status' => $s->status,
            'mitra' => [
                'id' => $s->customer_id, 'code' => $s->customer?->customer_code, 'name' => $s->customer?->name,
                'pic' => $s->customer?->pic, 'phone' => $s->customer?->phone, 'email' => $s->customer?->email, 'address' => $s->customer?->address,
                'user_id' => $s->customer?->mitra_user_id,
            ],
            'bandwidth' => ['down' => $s->bandwidth_down, 'up' => $s->bandwidth_up, 'label' => $s->bandwidthLabel()],
            'price_per_mbps' => $s->price_per_mbps !== null ? (float) $s->price_per_mbps : null,
            'bandwidth_history' => $s->bandwidthChanges->map(fn ($h) => $this->presentBandwidth($h) + [
                'editable' => $this->mitras->bandwidthEditable($s, $h),
            ])->values(),
            'invoiced_until' => $this->mitras->invoicedUntil($s)?->toDateString(),
            'next_month' => (function () use ($s) {
                $plan = $this->mitras->nextMonthPlan($s);

                return ['period' => $plan['month']->format('Y-m'), 'confirmed' => $plan['confirmed'], 'lines' => $plan['lines']];
            })(),
            'price_components' => $components,
            // Cashback dihitung per invoice (invoices[].cashback), bukan nominal tetap.
            'cashback' => ['payout_day' => $s->cashback_payout_day],
            'ip_monitoring' => [
                'ip_address' => $s->connection?->ip_address,
                'method' => $s->connection?->monitor_method,
                'state' => $s->connection?->ipMonitorState() ?? 'not_monitored',
                'priority' => 'high',
            ],
            'unpaid_invoices' => isset($s->unpaid_invoices) ? (int) $s->unpaid_invoices : null,
            'unpaid_total' => isset($s->unpaid_total) ? (float) $s->unpaid_total : null,
            'activation_date' => $s->activation_date?->toDateString(),
            'notes' => $s->notes,
        ];
    }

    /**
     * Satu bulan invoice mitra: {period, internet, pokok (null bila pokok 0), cashback}.
     *
     * @param  array<string, Billing>  $billings
     * @return array<string, mixed>
     */
    /** @return array<string, mixed> */
    private function billingPeriodOf(Billing $b): ?string
    {
        $p = $b->billingPeriod;

        return $p ? sprintf('%04d-%02d', $p->year, $p->month) : null;
    }

    private function presentInvoice(Billing $b): array
    {
        return [
            'id' => $b->id,
            'invoice_number' => $b->invoice_number,
            'period' => $b->period_start?->format('Y-m'), // bulan pemakaian
            'billing_period' => $this->billingPeriodOf($b),
            'status' => $b->status,
            'base_price' => (float) ($b->price_breakdown['base_price'] ?? 0),
            'rows' => $b->mitraInvoiceRows(), // invoice 1: pokok + admin + BHP USO (yang dibayar)
            'total_amount' => (float) $b->total_amount,
            // Invoice 2: rincian tagihan internet, hanya informasi (bukan tagihan).
            'internet' => ['rows' => $b->mitraInternetRows(), 'total' => $b->mitraInternetTotal()],
            'cashback' => $b->mitraCashback(), // invoice 1 − invoice 2
            'price_breakdown' => $b->price_breakdown,
            'paid_amount' => $b->paidAmount(),
            'outstanding' => $b->outstandingAmount(),
            'due_date' => $b->due_date?->toDateString(),
            'paid_at' => $b->paid_at?->toDateTimeString(),
        ];
    }
}
