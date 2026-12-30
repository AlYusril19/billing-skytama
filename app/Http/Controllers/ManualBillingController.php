<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\ManualBillingRequest;
use App\Services\Billing\ManualBillingService;
use App\Services\Billing\ManualBillingWindow;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Tagihan manual masa migrasi: isi per pelanggan → persetujuan superadmin / owner. Lihat ManualBillingService. */
class ManualBillingController extends Controller
{
    public function __construct(private ManualBillingService $manual, private ManualBillingWindow $window) {}

    public function index(Request $request): View|RedirectResponse
    {
        $data = $request->validate([
            'status' => ['nullable', 'in:pending,approved,rejected,all'],
            'customer_id' => ['nullable', 'integer'],
        ]);
        if (! empty($data['customer_id'])) {
            return redirect()->route('manual-billings.customer', Customer::findOrFail($data['customer_id']));
        }

        $status = $data['status'] ?? 'pending';
        $canApprove = ManualBillingService::canApprove($request->user());
        $requests = ManualBillingRequest::query()
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->with(['customer', 'requester:id,name', 'decider:id,name'])
            ->latest('id')->paginate(20)->withQueryString();

        return view('manual-billings.index', [
            'requests' => $requests,
            'conflicts' => $requests->getCollection()->where('status', ManualBillingRequest::STATUS_PENDING)
                ->mapWithKeys(fn (ManualBillingRequest $r) => [$r->id => $this->manual->conflict($r)]),
            'status' => $status,
            'counts' => ManualBillingRequest::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'canApprove' => $canApprove,
            'settings' => $this->window->settings(),
            'closed' => $this->window->closedReason(),
            'customers' => Customer::query()->whereHas('services')->orderBy('name')->get(['id', 'name', 'alias', 'customer_code', 'village', 'phone']),
        ]);
    }

    public function customer(Request $request, Customer $customer): View
    {
        return view('manual-billings.customer', [
            'customer' => $customer,
            'services' => $this->manual->services($customer)->map(fn ($s) => ['service' => $s, 'months' => $this->manual->months($s)]),
            'pending' => $this->manual->pendingFor($customer),
            'closed' => $this->window->closedReason(),
            'settings' => $this->window->settings(),
            'lastMonth' => $this->window->lastMonth(),
            'direct' => ManualBillingService::canApprove($request->user()),
        ]);
    }

    public function store(Request $request, Customer $customer): RedirectResponse
    {
        // Hanya bulan yang dicentang yang dikirim ke pengajuan.
        $request->merge(['items' => collect((array) $request->input('items'))->filter(fn ($i) => ! empty($i['selected']))->all()]);
        $data = $request->validate(ManualBillingService::rules(), ManualBillingService::messages());

        try {
            $saved = $this->manual->submit($customer, $data, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $count = count($saved->items);

        return $saved->status === ManualBillingRequest::STATUS_APPROVED
            ? redirect()->route('manual-billings.customer', $customer)->with('success', "{$count} bulan tagihan {$customer->name} sudah disesuaikan.")
            : redirect()->route('manual-billings.index')->with('success', "Pengajuan {$count} bulan tagihan {$customer->name} terkirim. Tagihan berubah setelah disetujui superadmin / owner.");
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'submit_until' => ['required_if_accepted:enabled', 'nullable', 'date_format:Y-m-d'],
            'max_month' => ['required_if_accepted:enabled', 'nullable', 'date_format:Y-m'],
        ], [
            'submit_until.required_if_accepted' => 'Isi tanggal terakhir pengajuan.',
            'max_month.required_if_accepted' => 'Isi bulan tagihan terakhir yang boleh diubah.',
        ]);

        $this->window->save([
            'enabled' => $request->boolean('enabled'),
            'submit_until' => $data['submit_until'] ?? null,
            'max_month' => $data['max_month'] ?? null,
        ]);

        return back()->with('success', 'Batas waktu tagihan manual disimpan.');
    }

    public function approve(Request $request, ManualBillingRequest $manualBilling): RedirectResponse
    {
        $data = $request->validate(['decision_note' => ['nullable', 'string', 'max:500']]);

        try {
            $this->manual->approve($manualBilling, $request->user(), $data['decision_note'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Tagihan manual {$manualBilling->customer?->name} disetujui dan diterapkan.");
    }

    public function reject(Request $request, ManualBillingRequest $manualBilling): RedirectResponse
    {
        $data = $request->validate(['decision_note' => ['required', 'string', 'min:3', 'max:500']], ['decision_note.required' => 'Alasan penolakan wajib diisi.']);

        try {
            $this->manual->reject($manualBilling, $request->user(), $data['decision_note']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Pengajuan tagihan manual {$manualBilling->customer?->name} ditolak.");
    }
}
