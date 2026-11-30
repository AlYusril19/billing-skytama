<?php

namespace App\Services\Portal;

use App\Models\Billing;
use App\Models\Customer;
use App\Models\CustomerChangeRequest;
use App\Models\CustomerDeposit;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Models\ServiceRefund;
use App\Services\Deposit\DepositService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Data portal pelanggan. SETIAP query diawali filter customer_id milik akun yang
 * login — tidak ada method yang menerima ID customer dari request. Data milik
 * customer lain menghasilkan 404 (tidak membocorkan keberadaannya).
 *
 * Tagihan yang dibatalkan tidak ditampilkan ke pelanggan (koreksi internal).
 */
class PortalQueryService
{
    public const BILLING_FILTERS = ['all', 'unpaid', 'paid', 'overdue'];

    public function __construct(private DepositService $deposits) {}

    public static function billingFilterRules(): array
    {
        return [
            'status' => ['nullable', 'in:'.implode(',', self::BILLING_FILTERS)],
            'period' => ['nullable', 'date_format:Y-m'],
        ];
    }

    /** Ringkasan dashboard pelanggan. */
    public function dashboard(Customer $customer): array
    {
        $service = $customer->service()->with('package')->first();
        $unpaid = $this->billingQuery($customer)->unpaid()->withSum('payments', 'amount')->orderBy('due_date')->get();

        return [
            'customer' => $customer,
            'service' => $service,
            'unpaid_total' => round($unpaid->sum(fn (Billing $b) => $b->outstandingAmount()), 2),
            'unpaid_count' => $unpaid->count(),
            'overdue_count' => $unpaid->filter(fn (Billing $b) => $b->isOverdue())->count(),
            'next_due' => $unpaid->first(),
            'latest_billings' => $this->billingQuery($customer)->with('billingPeriod')->withSum('payments', 'amount')
                ->latest('due_date')->latest('id')->limit(5)->get(),
            'balance' => $this->deposits->balance($customer),
            'pending_refund' => ServiceRefund::query()->where('customer_id', $customer->id)
                ->where('status', ServiceRefund::STATUS_PENDING)->latest('id')->first(),
            'pending_transactions' => OnlinePayment::query()->where('customer_id', $customer->id)
                ->where('status', OnlinePayment::STATUS_PENDING)->where('expires_at', '>', now())->latest('id')->limit(3)->get(),
        ];
    }

    /** Daftar tagihan dengan filter status & periode (YYYY-MM). */
    public function billings(Customer $customer, array $filters, int $perPage = 12)
    {
        $status = $filters['status'] ?? 'all';

        return $this->billingQuery($customer)
            ->with('billingPeriod')
            ->withSum('payments', 'amount')
            ->when($status === 'unpaid', fn ($q) => $q->unpaid())
            ->when($status === 'paid', fn ($q) => $q->where('status', Billing::STATUS_PAID))
            ->when($status === 'overdue', fn ($q) => $q->overdue())
            ->when($filters['period'] ?? null, function ($q, string $period) {
                [$year, $month] = array_map('intval', explode('-', $period));
                $q->whereHas('billingPeriod', fn ($p) => $p->where('year', $year)->where('month', $month));
            })
            ->latest('due_date')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** @throws ModelNotFoundException tagihan bukan milik customer ini */
    public function billing(Customer $customer, string $invoiceNumber): Billing
    {
        return $this->billingQuery($customer)
            ->where('invoice_number', $invoiceNumber)
            ->with([
                'billingPeriod',
                'customerService',
                'payments' => fn ($q) => $q->latest('payment_date')->latest('id'),
                'compensationApplications.compensation',
            ])
            ->firstOrFail();
    }

    /** Riwayat pembayaran (semua tagihan milik customer). */
    public function payments(Customer $customer, int $perPage = 15)
    {
        return Payment::query()
            ->whereHas('billing', fn ($q) => $q->where('customer_id', $customer->id))
            ->with(['billing' => fn ($q) => $q->withSum('payments', 'amount')])
            ->latest('payment_date')
            ->latest('id')
            ->paginate($perPage, ['*'], 'payments_page')
            ->withQueryString();
    }

    /** Riwayat deposit + alokasi + refund saldo. */
    public function deposits(Customer $customer)
    {
        return CustomerDeposit::query()
            ->where('customer_id', $customer->id)
            ->with(['allocations.billing:id,invoice_number', 'refunds', 'service:id,service_number'])
            ->latest('received_date')
            ->latest('id')
            ->limit(50)
            ->get();
    }

    /** Refund layanan (antrian refund putus layanan) milik customer. */
    public function refunds(Customer $customer)
    {
        return ServiceRefund::query()->where('customer_id', $customer->id)->latest('id')->limit(20)->get();
    }

    /** Transaksi online (pembayaran tagihan & isi saldo). */
    public function transactions(Customer $customer, int $limit = 20)
    {
        return OnlinePayment::query()
            ->where('customer_id', $customer->id)
            ->with('billing:id,invoice_number')
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /** @throws ModelNotFoundException transaksi bukan milik customer ini */
    public function transaction(Customer $customer, string $orderId): OnlinePayment
    {
        return OnlinePayment::query()
            ->where('customer_id', $customer->id)
            ->where('merchant_order_id', $orderId)
            ->with('billing.billingPeriod')
            ->firstOrFail();
    }

    public function changeRequests(Customer $customer)
    {
        return CustomerChangeRequest::query()->where('customer_id', $customer->id)->latest('id')->limit(10)->get();
    }

    private function billingQuery(Customer $customer): Builder
    {
        return Billing::query()
            ->where('customer_id', $customer->id)
            ->where('status', '!=', Billing::STATUS_CANCELLED);
    }
}
