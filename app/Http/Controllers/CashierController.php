<?php

namespace App\Http\Controllers;

use App\Models\CashierReceipt;
use App\Models\Customer;
use App\Models\User;
use App\Http\Controllers\Concerns\HandlesReceiptPrinting;
use App\Services\Cashier\CashierService;
use App\Services\PublicCatalog\PublicCatalogService;
use App\Services\Receipts\ReceiptPrintGuard;
use App\Services\Receipts\UnpaidBillingsSummary;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use App\Services\Cashier\CashierGeofenceService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Loket kasir (tunai): layani pelanggan → simpan → kwitansi 58mm; laporan kas harian.
 */
class CashierController extends Controller
{
    use HandlesReceiptPrinting;

    public function __construct(private CashierService $cashier, private CashierGeofenceService $geofence) {}

    public function index(Request $request): View
    {
        $customer = $request->filled('pelanggan')
            ? Customer::query()->find($request->integer('pelanggan'))
            : null;

        return view('cashier.index', [
            'customer' => $customer,
            'bills' => $customer ? $this->cashier->unpaidBillings($customer) : collect(),
            'today' => $this->cashier->report(today(), $request->user()->id)['summary'],
            'geofence' => $this->geofence->appliesTo($request->user()),
        ]);
    }

    /** Cek lokasi browser kasir (JSON) untuk status di halaman loket; penegakan tetap di store(). */
    public function location(Request $request): JsonResponse
    {
        $loc = $request->validate(CashierGeofenceService::rules());

        return response()->json(['data' => $this->geofence->evaluate($request->user(), $loc)]);
    }

    /** Pencarian pelanggan untuk Select2 (JSON). */
    public function customers(Request $request): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100']]);

        return response()->json(['results' => $this->cashier->searchCustomers((string) $request->query('q', ''))])
            ->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'billing_ids' => ['array'],
            'billing_ids.*' => ['integer'],
            'cash_received' => ['required', 'numeric', 'min:1', 'max:999999999'],
            'to_deposit' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:255'],
        ] + CashierGeofenceService::rules(), [
            'cash_received.required' => 'Isi uang yang diterima dari pelanggan.',
            'cash_received.min' => 'Isi uang yang diterima dari pelanggan.',
        ]);

        $location = $this->geofence->assertAllowed($request->user(), $data, 'web');

        $receipt = $this->cashier->pay(
            Customer::findOrFail($data['customer_id']),
            $data['billing_ids'] ?? [],
            (float) $data['cash_received'],
            (bool) ($data['to_deposit'] ?? false),
            $request->user(),
            $data['notes'] ?? null,
        );
        $this->geofence->recordPayment($receipt, $location, $data, 'web');

        return redirect()->route('cashier.receipt', [$receipt, 'cetak' => 1]);
    }

    /** Kwitansi 58mm. ?cetak=1 langsung membuka dialog cetak; ?ulang=1 = cetak ulang (diaudit). */
    public function receipt(Request $request, CashierReceipt $receipt): View
    {
        $user = $request->user();
        abort_unless(app(ReceiptPrintGuard::class)->canView($receipt, $user), 403);

        $receipt->load('customer', 'cashier:id,name');

        $backUrl = $user->can('cashier.operate') ? route('cashier.report') : url()->previous();
        $state = $this->receiptPrintState($request, $receipt, $backUrl);
        if ($state['blocked']) {
            return $state['blocked'];
        }

        return view('receipts.thermal', [
            'company' => app(PublicCatalogService::class)->company(),
            'number' => $receipt->receipt_number,
            'date' => $receipt->received_at,
            'customer' => $receipt->customer,
            'items' => $receipt->items,
            'total' => (float) $receipt->total_paid,
            'deposit' => (float) $receipt->deposit_amount,
            'cash' => (float) $receipt->cash_received,
            'change' => (float) $receipt->change_amount,
            'method' => 'Tunai',
            'paidOff' => $receipt->paidOff(),
            'staff' => $receipt->cashier?->name,
            'staffRole' => 'Kasir',
            'reprint' => $state['reprint'],
            'printMode' => $state['print'],
            'remaining' => $state['remaining'],
            'backUrl' => $backUrl,
            'reprintUrl' => route('cashier.receipt', [$receipt, 'ulang' => 1]),
            'newUrl' => $user->can('cashier.operate') ? route('cashier.index') : null,
            'unpaid' => app(UnpaidBillingsSummary::class)->forCustomer($receipt->customer_id),
        ]);
    }

    /** Laporan kas: kasir = transaksinya sendiri hari ini; cashier.report = semua kasir, tanggal bebas. */
    public function report(Request $request): View
    {
        $user = $request->user();
        $full = $user->can('cashier.report');

        $request->validate([
            'tanggal' => ['nullable', 'date'],
            'kasir' => ['nullable', 'integer'],
        ]);

        $date = $full && $request->filled('tanggal') ? Carbon::parse($request->query('tanggal')) : today();
        $cashierId = $full ? ($request->integer('kasir') ?: null) : $user->id;

        return view('cashier.report', $this->cashier->report($date, $cashierId) + [
            'full' => $full,
            'cashierId' => $cashierId,
            'cashiers' => $full ? User::query()->whereIn('id', CashierReceipt::query()->select('cashier_user_id')->distinct())->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }
}
