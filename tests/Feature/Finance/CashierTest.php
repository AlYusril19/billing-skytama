<?php

namespace Tests\Feature\Finance;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\CashierReceipt;
use App\Models\CustomerDeposit;
use App\Models\Payment;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Support\Permissions;

/**
 * Kasir loket: pembayaran tunai langsung sah, kwitansi 58mm, laporan kas harian.
 */
class CashierTest extends FinanceTestCase
{
    private User $kasir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kasir = User::factory()->withBillingRole(Permissions::CASHIER)->create(['name' => 'Kasir Ratna']);
    }

    /** Pelanggan dengan tagihan Oktober & November (masing-masing 150.000). */
    private function customerWithTwoBills(): array
    {
        $this->travelTo('2026-10-01');
        $service = $this->activeService('2026-06-01', customer: $this->makeCustomer(['name' => 'Siti Aisyah', 'alias' => 'Ica']));
        app(BillingService::class)->generate($this->period(2026, 10));
        $this->travelTo('2026-11-01');
        app(BillingService::class)->generate($this->period(2026, 11));
        $this->travelTo('2026-11-30 09:15');

        $bills = Billing::where('customer_service_id', $service->id)->orderBy('due_date')->get();

        return [$service->customer, $bills[0], $bills[1]];
    }

    public function test_cashier_role_only_reaches_the_cashier_pages(): void
    {
        $this->actingAs($this->kasir);

        $this->get(route('billings.dashboard'))->assertRedirect(route('cashier.index'));
        $this->get(route('cashier.index'))->assertOk()->assertSee('Cari pelanggan');
        $this->get(route('cashier.report'))->assertOk();
        $this->get(route('customers.index'))->assertForbidden();
        $this->get(route('billings.index'))->assertForbidden();
        $this->get(route('payments.report'))->assertForbidden();
    }

    public function test_cash_payment_settles_oldest_bills_and_returns_change(): void
    {
        [$customer, $oct, $nov] = $this->customerWithTwoBills();

        $this->actingAs($this->kasir)->getJson(route('cashier.customers', ['q' => 'ica']))->assertOk()
            ->assertJsonPath('results.0.alias', 'Ica')
            ->assertJsonPath('results.0.bills', 2)
            ->assertJsonPath('results.0.outstanding', 300000);

        $this->get(route('cashier.index', ['pelanggan' => $customer->id]))->assertOk()
            ->assertSee($oct->invoice_number)->assertSee($nov->invoice_number);

        $response = $this->post(route('cashier.store'), [
            'customer_id' => $customer->id,
            'billing_ids' => [$nov->id, $oct->id],
            'cash_received' => 350000,
        ]);

        $receipt = CashierReceipt::sole();
        $response->assertRedirect(route('cashier.receipt', [$receipt, 'cetak' => 1]));
        $this->assertSame('KWK-261130-0001', $receipt->receipt_number);
        $this->assertEquals(300000, $receipt->total_paid);
        $this->assertEquals(50000, $receipt->change_amount);
        $this->assertSame(['paid', 'paid'], [$oct->fresh()->status, $nov->fresh()->status]);
        $this->assertSame([$oct->invoice_number, $nov->invoice_number], array_column($receipt->items, 'invoice_number'));

        $payments = Payment::orderBy('id')->get();
        $this->assertSame(['cash', 'cash'], $payments->pluck('payment_method')->all());
        $this->assertSame([$receipt->id, $receipt->id], $payments->pluck('cashier_receipt_id')->all());
        $this->assertSame([$this->kasir->id, $this->kasir->id], $payments->pluck('created_by')->all());
        $this->assertTrue(AuditLog::where('event', 'cashier.payment')->exists());

        // Kwitansi 58mm.
        $this->get(route('cashier.receipt', $receipt))->assertOk()
            ->assertSee('size: 58mm auto', false)
            ->assertSee('KWK-261130-0001')->assertSee('Siti Aisyah')->assertSee('(Ica)')
            ->assertSee('Rp350.000')->assertSee('Rp50.000')->assertSee('LUNAS')->assertSee('Kasir Ratna');
        $this->get(route('cashier.receipt', [$receipt, 'cetak' => 1]))->assertOk()->assertDontSee('CETAK ULANG ke-');
        $this->get(route('cashier.receipt', [$receipt, 'ulang' => 1]))->assertOk()->assertSee('CETAK ULANG ke-1');
    }

    public function test_cashier_reprint_limited_to_three_on_transaction_day_then_needs_admin(): void
    {
        [$customer, $oct] = $this->customerWithTwoBills();
        $this->actingAs($this->kasir)->post(route('cashier.store'), ['customer_id' => $customer->id, 'billing_ids' => [$oct->id], 'cash_received' => 150000]);
        $receipt = CashierReceipt::sole();

        // Mode lihat: kertas tidak bisa dicetak; tidak dihitung.
        $this->get(route('cashier.receipt', $receipt))->assertOk()->assertSee('Mode lihat')->assertSee('class="no-print"', false);

        $this->get(route('cashier.receipt', [$receipt, 'cetak' => 1]))->assertOk()->assertSee('Transaksi tersimpan');
        foreach ([1, 2, 3] as $n) {
            $this->get(route('cashier.receipt', [$receipt, 'ulang' => 1]))->assertOk()->assertSee('CETAK ULANG ke-'.$n);
        }
        // Reload ?cetak=1 juga dihitung sebagai cetak ulang → sudah habis.
        $this->get(route('cashier.receipt', [$receipt, 'cetak' => 1]))->assertOk()
            ->assertSee('Cetak ulang perlu persetujuan admin')->assertSee('Batas cetak ulang mandiri');

        $this->post(route('receipts.reprint-requests.store'), ['type' => 'kasir', 'id' => $receipt->id, 'reason' => 'HP kasir restart'])
            ->assertSessionHas('success');
        $request = \App\Models\ReceiptReprintRequest::sole();
        $this->assertSame('pending', $request->status);
        $this->get(route('cashier.receipt', [$receipt, 'ulang' => 1]))->assertSee('Menunggu admin');
        // Kasir tidak bisa menyetujui sendiri.
        $this->post(route('receipts.reprint-requests.approve', $request))->assertForbidden();

        $this->actingAs($this->user)->get(route('receipts.reprint-requests.index'))->assertOk()
            ->assertSee($receipt->receipt_number)->assertSee('HP kasir restart');
        $this->post(route('receipts.reprint-requests.approve', $request))->assertSessionHas('success');

        $this->actingAs($this->kasir)->get(route('cashier.receipt', [$receipt, 'ulang' => 1]))->assertSee('CETAK ULANG ke-4');
        $this->assertSame('used', $request->fresh()->status);
        $this->get(route('cashier.receipt', [$receipt, 'ulang' => 1]))->assertSee('Cetak ulang perlu persetujuan admin');

        // Ditolak → tidak bisa cetak.
        $this->post(route('receipts.reprint-requests.store'), ['type' => 'kasir', 'id' => $receipt->id, 'reason' => 'Minta lagi ya']);
        $second = \App\Models\ReceiptReprintRequest::latest('id')->first();
        $this->actingAs($this->user)->post(route('receipts.reprint-requests.reject', $second), ['note' => 'Sudah cukup']);
        $this->actingAs($this->kasir)->get(route('cashier.receipt', [$receipt, 'ulang' => 1]))->assertSee('ditolak: Sudah cukup');

        // Admin tanpa batas.
        $this->actingAs($this->user)->get(route('cashier.receipt', [$receipt, 'ulang' => 1]))->assertSee('CETAK ULANG ke-5');
        $this->assertSame(5, \App\Models\AuditLog::where('event', 'cashier.receipt_reprinted')->count());
    }

    public function test_cashier_cannot_reprint_receipt_from_previous_day_without_approval(): void
    {
        [$customer, $oct] = $this->customerWithTwoBills();
        $this->actingAs($this->kasir)->post(route('cashier.store'), ['customer_id' => $customer->id, 'billing_ids' => [$oct->id], 'cash_received' => 150000]);
        $receipt = CashierReceipt::sole();
        $this->get(route('cashier.receipt', [$receipt, 'cetak' => 1]))->assertOk();

        $this->travelTo('2026-12-01 08:00');
        $this->get(route('cashier.receipt', [$receipt, 'ulang' => 1]))->assertSee('sebelum hari ini');
    }

    public function test_short_cash_pays_last_bill_partially(): void
    {
        [$customer, $oct, $nov] = $this->customerWithTwoBills();

        $this->actingAs($this->kasir)->post(route('cashier.store'), [
            'customer_id' => $customer->id, 'billing_ids' => [$oct->id, $nov->id], 'cash_received' => 200000,
        ])->assertRedirect();

        $this->assertSame('paid', $oct->fresh()->status);
        $this->assertSame('unpaid', $nov->fresh()->status);
        $this->assertEquals(100000, $nov->fresh()->outstandingAmount());
        $receipt = CashierReceipt::sole();
        $this->assertFalse($receipt->paidOff());
        $this->assertEquals(0, $receipt->change_amount);
        $this->get(route('cashier.receipt', $receipt))->assertSee('BAYAR SEBAGIAN')->assertSee('Sisa tagihan Rp100.000')
            ->assertSee('TAGIHAN BELUM DIBAYAR')->assertSee('Total belum dibayar');
    }

    public function test_receipts_list_bills_still_unpaid_at_print_time(): void
    {
        [, $oct, $nov] = $this->customerWithTwoBills();

        // Admin: bayar Oktober → kwitansi menyebut November yang belum dibayar.
        $this->post(route('billings.payments.store', $oct), ['amount' => 150000, 'payment_date' => '2026-11-30', 'payment_method' => 'cash']);
        $octPayment = Payment::sole();
        $this->get(route('payments.receipt', [$octPayment, 'cetak' => 1]))->assertOk()
            ->assertSee('TAGIHAN BELUM DIBAYAR')->assertSee($nov->invoice_number)->assertSee('Rp150.000')
            ->assertDontSee('Tidak ada tagihan lain');

        // Kasir: lunasi November → kwitansi kasir tanpa tunggakan.
        $this->actingAs($this->kasir)->post(route('cashier.store'), ['customer_id' => $nov->customer_id, 'billing_ids' => [$nov->id], 'cash_received' => 150000]);
        $this->get(route('cashier.receipt', CashierReceipt::sole()))->assertOk()
            ->assertDontSee('TAGIHAN BELUM DIBAYAR')->assertSee('Tidak ada tagihan lain yang belum dibayar');

        // Cetak ulang kwitansi Oktober memakai kondisi terbaru.
        $this->actingAs($this->user)->get(route('payments.receipt', $octPayment))->assertOk()
            ->assertDontSee('TAGIHAN BELUM DIBAYAR')->assertSee('Tidak ada tagihan lain yang belum dibayar');
    }

    public function test_leftover_can_become_deposit_only_when_no_arrears_remain(): void
    {
        [$customer, $oct, $nov] = $this->customerWithTwoBills();
        $this->actingAs($this->kasir);

        // Tagihan November tidak dipilih → masih ada tunggakan → ditolak, tidak ada yang tersimpan.
        $this->post(route('cashier.store'), [
            'customer_id' => $customer->id, 'billing_ids' => [$oct->id], 'cash_received' => 200000, 'to_deposit' => 1,
        ])->assertSessionHasErrors('amount');
        $this->assertSame(0, CashierReceipt::count());
        $this->assertSame('unpaid', $oct->fresh()->status);

        $this->post(route('cashier.store'), [
            'customer_id' => $customer->id, 'billing_ids' => [$oct->id, $nov->id], 'cash_received' => 400000, 'to_deposit' => 1,
        ])->assertRedirect();

        $receipt = CashierReceipt::sole();
        $this->assertEquals(100000, $receipt->deposit_amount);
        $this->assertEquals(0, $receipt->change_amount);
        $this->assertEquals(400000, $receipt->cashKept());
        $this->assertEquals(100000, CustomerDeposit::sole()->amount);
        $this->assertSame($receipt->customer_deposit_id, CustomerDeposit::sole()->id);
    }

    public function test_daily_report_shows_own_transactions_today_for_cashier_and_all_for_admin(): void
    {
        [$customer, $oct, $nov] = $this->customerWithTwoBills();
        $other = User::factory()->withBillingRole(Permissions::CASHIER)->create(['name' => 'Kasir Sukma']);

        $this->actingAs($this->kasir)->post(route('cashier.store'), ['customer_id' => $customer->id, 'billing_ids' => [$oct->id], 'cash_received' => 150000]);
        $this->actingAs($other)->post(route('cashier.store'), ['customer_id' => $customer->id, 'billing_ids' => [$nov->id], 'cash_received' => 200000]);
        [$mine, $theirs] = CashierReceipt::orderBy('id')->get();

        $this->actingAs($this->kasir)->get(route('cashier.report', ['tanggal' => '2026-11-01', 'kasir' => $other->id]))->assertOk()
            ->assertSee($mine->receipt_number)->assertDontSee($theirs->receipt_number)
            ->assertSee('Rp150.000')->assertDontSee('Semua kasir');
        // Kwitansi kasir lain tidak bisa dibuka.
        $this->get(route('cashier.receipt', $theirs))->assertForbidden();

        $this->actingAs($this->user)->get(route('cashier.report'))->assertOk()
            ->assertSee($mine->receipt_number)->assertSee($theirs->receipt_number)
            ->assertSee('Kasir Ratna')->assertSee('Kasir Sukma')->assertSee('Rp300.000');
        $this->get(route('cashier.report', ['tanggal' => '2026-11-29']))->assertOk()->assertSee('Belum ada transaksi');
    }

    public function test_admin_can_print_58mm_receipt_for_payments_recorded_on_billing_page(): void
    {
        [, $oct] = $this->customerWithTwoBills();

        $this->post(route('billings.payments.store', $oct), ['amount' => 150000, 'payment_date' => '2026-11-30', 'payment_method' => 'cash'])
            ->assertRedirect(route('billings.show', $oct))
            ->assertSessionHas('receipt_payment_id');
        $payment = Payment::sole();

        $this->get(route('billings.show', $oct))->assertSee(route('payments.receipt', $payment), false);
        $this->get(route('payments.receipt', [$payment, 'cetak' => 1]))->assertOk()
            ->assertSee('KWP-261130-')->assertSee('size: 58mm auto', false)->assertSee('LUNAS')->assertSee('window.print()', false);

        // Pembayaran dari loket kasir → kwitansi kasirnya.
        [$customer] = [$oct->customer];
        $nov = Billing::where('customer_id', $customer->id)->unpaid()->sole();
        $this->actingAs($this->kasir)->post(route('cashier.store'), ['customer_id' => $customer->id, 'billing_ids' => [$nov->id], 'cash_received' => 150000]);
        $cashierPayment = Payment::where('billing_id', $nov->id)->sole();
        $this->actingAs($this->user)->get(route('payments.receipt', $cashierPayment))
            ->assertRedirect(route('cashier.receipt', [$cashierPayment->cashier_receipt_id]));
    }

    public function test_billing_list_offers_receipt_shortcut_for_paid_bills(): void
    {
        [, $oct, $nov] = $this->customerWithTwoBills();
        $this->post(route('billings.payments.store', $oct), ['amount' => 150000, 'payment_date' => '2026-11-30', 'payment_method' => 'cash']);
        $payment = Payment::sole();

        $this->get(route('billings.index'))->assertOk()
            ->assertSee(route('billings.receipt', [$oct, 'cetak' => 1]), false)
            ->assertDontSee(route('billings.receipt', [$nov, 'cetak' => 1]), false);

        $this->get(route('billings.receipt', [$oct, 'cetak' => 1]))
            ->assertRedirect(route('payments.receipt', [$payment, 'cetak' => 1]));
        $this->get(route('billings.receipt', $nov))
            ->assertRedirect(route('billings.show', $nov))->assertSessionHas('error');
    }
}
