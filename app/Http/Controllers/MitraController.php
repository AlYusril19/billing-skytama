<?php

namespace App\Http\Controllers;

use App\Models\Billing;
use App\Models\CustomerService;
use App\Models\MitraBandwidthChange;
use App\Models\MitraInvoiceTakedown;
use App\Services\CustomerService\DedicatedPricing;
use App\Services\Mitra\MitraPaymentConfirmationService;
use App\Services\Mitra\MitraService;
use App\Services\Mitra\MitraTakedownService;
use Illuminate\Http\Request;

/**
 * Menu Mitra Reseller: daftar mitra, tarif per mitra (biaya admin %, BHP USO %, komponen lain),
 * dua invoice bulanan (tagihan internet prorata bandwidth + admin & BHP USO dari pokok, dan tagihan pokok),
 * serta cashback = tagihan pokok − tagihan internet.
 * Route: lihat = mitras.view, daftar / ubah / buat invoice = mitras.manage.
 */
class MitraController extends Controller
{
    public function __construct(private MitraService $mitras, private MitraTakedownService $takedowns) {}

    public function index(Request $request)
    {
        $filters = $request->validate(MitraService::filterRules());

        return view('mitras.index', [
            'filters' => $filters,
            'mitras' => $this->mitras->filter($filters),
            'summary' => $this->mitras->summary(),
            // Permintaan take down invoice yang menunggu (tampil untuk semua; tombol putuskan hanya untuk superadmin / owner).
            'takedowns' => MitraInvoiceTakedown::query()->where('status', MitraInvoiceTakedown::STATUS_PENDING)
                ->with(['customerService.customer', 'requester', 'billingPeriod'])->latest('id')->get(),
            'canApprove' => MitraTakedownService::canApprove($request->user()),
            // Konfirmasi pembayaran dari portal mitra yang menunggu dicek.
            'confirmations' => app(MitraPaymentConfirmationService::class)->pending(),
            'canDecide' => MitraPaymentConfirmationService::canDecide($request->user()),
        ]);
    }

    public function create()
    {
        $this->syncMitraAccounts();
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
        $plan = $this->mitras->nextMonthPlan($service);
        $nextPeriod = $plan['month']->format('Y-m');
        $invoicedUntil = $this->mitras->invoicedUntil($service);

        return view('mitras.show', [
            'plan' => $plan,
            'invoicedUntil' => $invoicedUntil,
            'editable' => $service->bandwidthChanges->mapWithKeys(fn ($c) => [$c->id => $this->mitras->bandwidthEditable($service, $c, $invoicedUntil)]),
            'takedowns' => $this->takedowns->pendingFor($service),
            'canApprove' => MitraTakedownService::canApprove(request()->user()),
            'confirmations' => \App\Models\MitraPaymentConfirmation::query()->where('customer_service_id', $service->id)
                ->with(['billing', 'destinationAccount', 'submitter'])
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->latest('id')->limit(10)->get(),
            'canDecide' => MitraPaymentConfirmationService::canDecide(request()->user()),
            'commentCounts' => \App\Models\Comment::query()->where('commentable_type', (new Billing)->getMorphClass())
                ->whereIn('commentable_id', Billing::where('customer_service_id', $service->id)->select('id'))
                ->selectRaw('commentable_id, COUNT(*) as total')->groupBy('commentable_id')->pluck('total', 'commentable_id'),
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

        return response()->json(['data' => $this->mitras->preview($service, $data['base_price'] ?? 0, $data['period'], $data['sla_downtime_hours'] ?? 0) + [
            'suggested_downtime_hours' => $this->mitras->suggestedDowntime($service, $data['period']),
        ]]);
    }

    public function edit(CustomerService $service)
    {
        $this->ensure($service);

        $service->load('customer');
        $this->syncMitraAccounts();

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

    /** POST: invoice bulanan mitra {period: Y-m, base_price (pokok tagihan), sla_downtime_hours?, due_date?, notes?}. */
    public function invoice(Request $request, CustomerService $service)
    {
        $this->ensure($service);
        $data = $request->validate(MitraService::invoiceRules());

        try {
            $billing = $this->mitras->invoice($service, $data);
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('mitras.show', $service)->with('success', self::invoicedMessage($billing, 'dibuat'));
    }

    /** PUT: ubah nominal invoice mitra yang belum dibayar. */
    public function reviseInvoice(Request $request, CustomerService $service, Billing $billing)
    {
        $this->ensure($service);
        abort_unless($billing->customer_service_id === $service->id, 404);
        $data = $request->validate(MitraService::reviseRules());

        try {
            $billings = $this->mitras->revise($billing, $data);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('mitras.show', $service)->with('success', self::invoicedMessage($billing, 'diubah'));
    }

    /** POST: lanjutkan bandwidth & harga per Mbps terakhir ke bulan berikutnya yang belum ber-invoice. */
    public function carryOverBandwidth(CustomerService $service)
    {
        $this->ensure($service);

        try {
            $row = $this->mitras->carryOverBandwidth($service);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('mitras.show', $service)->with('success', 'Bandwidth '.$row->bandwidth_down.' Mbps @ Rp '
            .number_format((float) $row->price_per_mbps, 0, ',', '.').' dilanjutkan mulai '.$row->effective_date->format('d/m/Y').'.');
    }

    /** POST: perubahan bandwidth / harga per Mbps mulai tanggal tertentu (upgrade, downgrade, ganti harga). */
    public function storeBandwidth(Request $request, CustomerService $service)
    {
        $this->ensure($service);

        try {
            $row = $this->mitras->addBandwidth($service, $request->validate(MitraService::bandwidthRules()));
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('mitras.show', $service)->with('success', 'Bandwidth '.$row->bandwidth_down.' Mbps berlaku mulai '.$row->effective_date->format('d/m/Y').'.');
    }

    /** PUT: perbaiki satu baris riwayat bandwidth (hanya bulan yang belum ber-invoice). */
    public function updateBandwidth(Request $request, CustomerService $service, MitraBandwidthChange $change)
    {
        $this->ensure($service);

        try {
            $this->mitras->updateBandwidth($service, $change, $request->validate(MitraService::bandwidthRules()));
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('mitras.show', $service)->with('success', 'Riwayat bandwidth diperbaiki.');
    }

    /** DELETE: hapus satu baris riwayat bandwidth yang salah (hanya bulan yang belum ber-invoice). */
    public function destroyBandwidth(CustomerService $service, MitraBandwidthChange $change)
    {
        $this->ensure($service);

        try {
            $this->mitras->deleteBandwidth($service, $change);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('mitras.show', $service)->with('success', 'Baris riwayat bandwidth dihapus.');
    }

    /** POST: ajukan take down invoice mitra satu bulan yang belum dibayar (disetujui superadmin / owner). */
    public function requestTakedown(Request $request, CustomerService $service, Billing $billing)
    {
        $this->ensure($service);
        abort_unless($billing->customer_service_id === $service->id, 404);
        $data = $request->validate(MitraTakedownService::requestRules());

        try {
            $takedown = $this->takedowns->request($billing, $data['reason'], $request->user());
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('mitras.show', $service)->with('success', $takedown->status === MitraInvoiceTakedown::STATUS_APPROVED
            ? "Invoice {$takedown->invoice_numbers} di-take down (dibatalkan)."
            : "Permintaan take down {$takedown->invoice_numbers} dikirim; menunggu persetujuan superadmin / owner.");
    }

    /** POST: setujui take down → invoice bulan itu dibatalkan. Hanya mitras.invoices.takedown. */
    public function approveTakedown(Request $request, MitraInvoiceTakedown $takedown)
    {
        $data = $request->validate(MitraTakedownService::decisionRules());

        try {
            $this->takedowns->approve($takedown, $request->user(), $data['decision_note'] ?? null);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Take down disetujui: {$takedown->fresh()->invoice_numbers} dibatalkan.");
    }

    /** POST: tolak take down. Hanya mitras.invoices.takedown. */
    public function rejectTakedown(Request $request, MitraInvoiceTakedown $takedown)
    {
        $data = $request->validate(MitraTakedownService::decisionRules());

        try {
            $this->takedowns->reject($takedown, $request->user(), $data['decision_note'] ?? null);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Take down {$takedown->invoice_numbers} ditolak.");
    }

    private static function invoicedMessage(Billing $billing, string $verb): string
    {
        $rp = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');

        return "Invoice {$billing->invoice_number} {$verb}: tagihan {$rp($billing->total_amount)}, rincian tagihan internet "
            .$rp($billing->mitraInternetTotal()).', cashback '.$rp($billing->mitraCashback()).' (dibuat setelah invoice lunas).';
    }

    private function ensure(CustomerService $service): void
    {
        abort_unless($service->isMitra(), 404);
    }

    /** Akun mitra Gudang yang belum pernah login ikut bisa dipilih (disalin dulu; gagal = daftar lama). */
    private function syncMitraAccounts(): void
    {
        app(\App\Services\Auth\ApiAuthService::class)->syncMitraAccounts(session('api_token'));
    }
}
