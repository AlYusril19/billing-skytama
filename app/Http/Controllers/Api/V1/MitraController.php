<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Billing;
use App\Models\CustomerService;
use App\Services\CustomerService\DedicatedPricing;
use App\Services\Mitra\MitraService;
use DomainException;
use Illuminate\Http\Request;

/**
 * API mitra reseller. Satu paket sistem untuk semua mitra; invoice dihitung per mitra tiap bulan:
 * harga pokok (penjualan mitra) + biaya admin % + BHP USO % (+ komponen lain) sesuai tarif mitra.
 * Lihat: mitras.view; daftar / ubah / invoice: mitras.manage.
 */
class MitraController extends Controller
{
    public function __construct(private MitraService $mitras) {}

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
     * POST /mitras/{service}/invoices/preview {base_price, period?: Y-m, sla_downtime_hours?} — hitung tanpa menyimpan.
     * Termasuk cashback bulan itu; sla_downtime_hours kosong = saran dari monitoring IP.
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
        $suggested = $this->mitras->suggestedDowntime($service, $period);

        return response()->json(['data' => $this->mitras->preview($service, $data['base_price'], $period, $data['sla_downtime_hours'] ?? $suggested) + [
            'period' => $period,
            'suggested_downtime_hours' => $suggested,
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
            'bandwidth_history' => $s->bandwidthChanges->map(fn ($h) => [
                'effective_date' => $h->effective_date->toDateString(),
                'bandwidth_down' => $h->bandwidth_down,
                'bandwidth_up' => $h->bandwidth_up,
                'price_per_mbps' => (float) $h->price_per_mbps,
                'notes' => $h->notes,
            ])->values(),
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

    /** @return array<string, mixed> */
    private function presentInvoice(Billing $b): array
    {
        return [
            'id' => $b->id,
            'invoice_number' => $b->invoice_number,
            'period' => $b->period_start?->format('Y-m'),
            'status' => $b->status,
            'base_price' => (float) ($b->price_breakdown['base_price'] ?? 0),
            'price_breakdown' => $b->price_breakdown,
            'total_amount' => (float) $b->total_amount,
            'cashback' => (float) ($b->price_breakdown['cashback']['amount'] ?? 0),
            'paid_amount' => $b->paidAmount(),
            'outstanding' => $b->outstandingAmount(),
            'due_date' => $b->due_date?->toDateString(),
            'paid_at' => $b->paid_at?->toDateTimeString(),
        ];
    }
}
