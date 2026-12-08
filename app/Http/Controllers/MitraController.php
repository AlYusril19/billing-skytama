<?php

namespace App\Http\Controllers;

use App\Models\Billing;
use App\Models\CustomerService;
use App\Services\CustomerService\DedicatedPricing;
use App\Services\Mitra\MitraService;
use Illuminate\Http\Request;

/**
 * Menu Mitra Reseller: daftar mitra, tarif per mitra (biaya admin %, BHP USO %, komponen lain),
 * invoice bulanan dari harga pokok penjualan mitra, dan cashback yang dihitung per invoice
 * (invoice − biaya internet per Mbps prorata upgrade & SLA − komponen invoice).
 * Route: lihat = mitras.view, daftar / ubah / buat invoice = mitras.manage.
 */
class MitraController extends Controller
{
    public function __construct(private MitraService $mitras) {}

    public function index(Request $request)
    {
        $filters = $request->validate(MitraService::filterRules());

        return view('mitras.index', [
            'filters' => $filters,
            'mitras' => $this->mitras->filter($filters),
            'summary' => $this->mitras->summary(),
        ]);
    }

    public function create()
    {
        $service = new CustomerService(['price_components' => app(DedicatedPricing::class)->defaults()]);
        $service->setRelation('customer', new \App\Models\Customer);

        return view('mitras.create', [
            'service' => $service,
            'creating' => true,
            'accounts' => $this->mitras->accountOptions(),
            'selectedAccount' => request()->integer('mitra_user_id') ?: null,
        ]);
    }

    public function store(Request $request)
    {
        $service = $this->mitras->create($request->validate(MitraService::rules(true)));

        return redirect()->route('mitras.show', $service)
            ->with('success', "Mitra {$service->customer->name} terdaftar ({$service->service_number}). Buat invoice tiap bulan dari halaman ini.");
    }

    public function show(CustomerService $service)
    {
        $this->ensure($service);
        $service->load(['customer', 'connection', 'package', 'bandwidthChanges.creator']);
        $nextPeriod = now()->format('Y-m');

        return view('mitras.show', [
            'service' => $service,
            'components' => app(DedicatedPricing::class)->normalize($service->price_components === null ? null : (array) $service->price_components),
            'invoices' => $this->mitras->invoices($service),
            'shares' => $service->revenueShares()->latest('id')->limit(12)->get(),
            'nextPeriod' => $nextPeriod,
            'suggestedDowntime' => $this->mitras->suggestedDowntime($service, $nextPeriod),
        ]);
    }

    /** GET (JSON): pratinjau invoice + cashback bulan itu, dan saran jam gangguan dari monitoring IP. */
    public function preview(Request $request, CustomerService $service)
    {
        $this->ensure($service);
        $rules = MitraService::invoiceRules();
        $data = $request->validate([
            'period' => $rules['period'],
            'base_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'sla_downtime_hours' => $rules['sla_downtime_hours'],
        ]);
        $suggested = $this->mitras->suggestedDowntime($service, $data['period']);

        return response()->json(['data' => $this->mitras->preview($service, $data['base_price'] ?? 0, $data['period'], $data['sla_downtime_hours'] ?? $suggested) + [
            'suggested_downtime_hours' => $suggested,
        ]]);
    }

    public function edit(CustomerService $service)
    {
        $this->ensure($service);

        $service->load('customer');

        return view('mitras.edit', [
            'service' => $service,
            'creating' => false,
            'accounts' => $this->mitras->accountOptions($service->customer),
            'selectedAccount' => $service->customer->mitra_user_id,
        ]);
    }

    public function update(Request $request, CustomerService $service)
    {
        $this->ensure($service);
        $this->mitras->update($service, $request->validate(MitraService::rules(false)));

        return redirect()->route('mitras.show', $service)->with('success', 'Data mitra diperbarui. Tarif baru dipakai untuk invoice berikutnya; perubahan bandwidth / harga per Mbps tercatat di riwayat sesuai tanggal berlaku.');
    }

    /** POST: invoice bulanan mitra {period: Y-m, base_price, sla_downtime_hours?, due_date?, notes?}. */
    public function invoice(Request $request, CustomerService $service)
    {
        $this->ensure($service);
        $data = $request->validate(MitraService::invoiceRules());

        try {
            $billing = $this->mitras->invoice($service, $data);
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('mitras.show', $service)
            ->with('success', "Invoice {$billing->invoice_number} dibuat: Rp ".number_format((float) $billing->total_amount, 0, ',', '.')
                .', cashback Rp '.number_format((float) ($billing->price_breakdown['cashback']['amount'] ?? 0), 0, ',', '.').' (cair setelah lunas).');
    }

    /** PUT: ubah nominal invoice mitra yang belum dibayar. */
    public function reviseInvoice(Request $request, CustomerService $service, Billing $billing)
    {
        $this->ensure($service);
        abort_unless($billing->customer_service_id === $service->id, 404);
        $data = $request->validate(MitraService::reviseRules());

        try {
            $billing = $this->mitras->revise($billing, $data);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('mitras.show', $service)
            ->with('success', "Invoice {$billing->invoice_number} diubah: Rp ".number_format((float) $billing->total_amount, 0, ',', '.').'.');
    }

    private function ensure(CustomerService $service): void
    {
        abort_unless($service->isMitra(), 404);
    }
}
