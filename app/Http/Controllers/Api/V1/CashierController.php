<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Billing;
use App\Models\CashierReceipt;
use App\Models\Customer;
use App\Models\User;
use App\Services\Cashier\CashierService;
use App\Services\Receipts\UnpaidBillingsSummary;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use App\Services\Cashier\CashierGeofenceService;
use Illuminate\Http\Request;

/**
 * API loket kasir untuk APK (mode kasir, wajib online). Aturan & transaksi sama persis
 * dengan loket web (CashierService): pembayaran tunai langsung sah, kwitansi KWK-…
 * Tambahan APK: client_uuid (idempotency) agar tekan ulang saat sinyal putus tidak membayar dua kali.
 */
class CashierController extends Controller
{
    public function __construct(private CashierService $cashier, private CashierGeofenceService $geofence) {}

    /**
     * Cek lokasi kasir sebelum melayani (APK menampilkan layar "di luar area kantor" bila ditolak).
     * Penegakan sebenarnya tetap di pay().
     */
    public function location(Request $request): JsonResponse
    {
        $loc = $request->validate(CashierGeofenceService::rules());

        return response()->json(['data' => $this->geofence->evaluate($this->user($request), $loc)]);
    }

    public function customers(Request $request): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100']]);

        return response()->json(['data' => $this->cashier->searchCustomers((string) $request->query('q', ''))])
            ->header('Cache-Control', 'no-store, private');
    }

    public function customer(Customer $customer): JsonResponse
    {
        return response()->json(['data' => [
            'customer' => $customer->only('id', 'customer_code', 'name', 'alias', 'phone', 'village', 'address', 'status'),
            'billings' => $this->cashier->unpaidBillings($customer)->map(fn (Billing $b) => [
                'id' => $b->id,
                'invoice_number' => $b->invoice_number,
                'period' => $b->billingPeriod
                    ? Carbon::create($b->billingPeriod->year, $b->billingPeriod->month, 1)->translatedFormat('F Y')
                    : $b->period_start?->translatedFormat('F Y'),
                'package' => $b->package_name,
                'due_date' => $b->due_date?->toDateString(),
                'overdue' => $b->due_date !== null && $b->due_date->isPast(),
                'total_amount' => (float) $b->total_amount,
                'outstanding' => $b->outstandingAmount(),
            ])->values(),
        ]])->header('Cache-Control', 'no-store, private');
    }

    /** 201 = transaksi baru; 200 = kiriman ulang UUID yang sama (kwitansi pertama dikembalikan). */
    public function pay(Request $request): JsonResponse
    {
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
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

        $user = $this->user($request);
        $location = $this->geofence->assertAllowed($user, $data, 'apk');

        $receipt = $this->cashier->pay(
            Customer::findOrFail($data['customer_id']),
            $data['billing_ids'] ?? [],
            (float) $data['cash_received'],
            (bool) ($data['to_deposit'] ?? false),
            $user,
            $data['notes'] ?? null,
            $data['client_uuid'],
        );
        $duplicate = (bool) $receipt->getAttribute('duplicate');
        if (! $duplicate) {
            $this->geofence->recordPayment($receipt, $location, $data, 'apk');
        }

        return response()->json([
            'message' => $duplicate ? 'Transaksi ini sudah tersimpan sebelumnya.' : 'Pembayaran tersimpan.',
            'data' => $this->present($receipt) + ['duplicate' => $duplicate],
        ], $duplicate ? 200 : 201);
    }

    /**
     * Status transaksi APK yang belum pasti (sinyal putus saat Bayar): 200 + kwitansi bila sudah
     * tersimpan, 404 bila belum pernah sampai ke server (aman dikirim ulang atau dibatalkan).
     */
    public function byUuid(Request $request, string $uuid): JsonResponse
    {
        abort_unless(\Illuminate\Support\Str::isUuid($uuid), 404);
        $receipt = CashierReceipt::with('customer', 'cashier:id,name')->where('client_uuid', strtolower($uuid))->first();
        if (! $receipt) {
            return response()->json(['message' => 'Transaksi belum tersimpan di server.'], 404);
        }
        abort_unless($receipt->cashier_user_id === $this->user($request)->id, 404);

        return response()->json(['data' => $this->present($receipt)]);
    }

    public function receipt(Request $request, CashierReceipt $receipt): JsonResponse
    {
        $user = $this->user($request);
        abort_unless($receipt->cashier_user_id === $user->id || $user->can('cashier.report'), 403, 'Kwitansi ini bukan milik Anda.');

        return response()->json(['data' => $this->present($receipt->load('customer', 'cashier:id,name'))]);
    }

    /** Laporan kas: kasir = transaksinya sendiri hari ini; cashier.report = semua kasir / tanggal bebas. */
    public function report(Request $request): JsonResponse
    {
        $request->validate(['date' => ['nullable', 'date'], 'cashier_id' => ['nullable', 'integer']]);
        $user = $this->user($request);
        $full = $user->can('cashier.report');
        $date = $full && $request->filled('date') ? Carbon::parse($request->query('date')) : today();
        $cashierId = $full ? ($request->integer('cashier_id') ?: null) : $user->id;
        $report = $this->cashier->report($date, $cashierId);

        return response()->json(['data' => [
            'date' => $date->toDateString(),
            'full' => $full,
            'summary' => $report['summary'],
            'receipts' => $report['receipts']->map(fn (CashierReceipt $r) => [
                'id' => $r->id,
                'receipt_number' => $r->receipt_number,
                'received_at' => $r->received_at?->toIso8601String(),
                'customer' => $r->customer?->only('id', 'customer_code', 'name'),
                'cashier' => $r->cashier?->name,
                'total_paid' => (float) $r->total_paid,
                'deposit_amount' => (float) $r->deposit_amount,
                'cash_received' => (float) $r->cash_received,
                'change_amount' => (float) $r->change_amount,
                'cancelled_at' => $r->cancelled_at?->toIso8601String(),
            ])->values(),
        ]])->header('Cache-Control', 'no-store, private');
    }

    /** Data kwitansi untuk dicetak APK (58mm). */
    private function present(CashierReceipt $r): array
    {
        return [
            'id' => $r->id,
            'receipt_number' => $r->receipt_number,
            'received_at' => $r->received_at?->toIso8601String(),
            'customer' => $r->customer?->only('id', 'customer_code', 'name', 'alias', 'village'),
            'cashier' => $r->cashier?->name,
            'items' => $r->items,
            'total_paid' => (float) $r->total_paid,
            'deposit_amount' => (float) $r->deposit_amount,
            'cash_received' => (float) $r->cash_received,
            'change_amount' => (float) $r->change_amount,
            'paid_off' => $r->paidOff(),
            'notes' => $r->notes,
            'cancelled_at' => $r->cancelled_at?->toIso8601String(),
            'unpaid_after' => collect(app(UnpaidBillingsSummary::class)->forCustomer($r->customer_id))
                ->only('total', 'count')->all(),
        ];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_if($user === null, 403, 'Endpoint ini membutuhkan login user, bukan API key.');

        return $user;
    }
}
