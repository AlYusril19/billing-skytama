<?php

namespace Tests\Feature\Finance;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\CustomerDeposit;
use App\Models\DepositAllocation;
use App\Models\Payment;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Deposit\DepositService;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LogicException;
use Spatie\Permission\Models\Role;

class DepositTest extends FinanceTestCase
{
    private function deposit($customer, float $amount, ?int $serviceId = null, string $date = '2026-10-25', string $source = 'manual'): CustomerDeposit
    {
        return app(DepositService::class)->record($customer, [
            'amount' => $amount,
            'received_date' => $date,
            'payment_method' => 'transfer',
            'reference_number' => 'TRF-'.$amount,
            'customer_service_id' => $serviceId,
            'source' => $source,
        ]);
    }

    public function test_deposit_is_rejected_while_customer_has_unpaid_billings_but_overpayment_still_works(): void
    {
        $this->travelTo('2026-11-06');
        $service = $this->activeService('2026-06-01');
        app(BillingService::class)->generate($this->period(2026, 11));
        $billing = Billing::sole();

        // Admin (web & service) tidak bisa mencatat deposit selama ada tunggakan.
        $this->get(route('deposits.create', ['customer_id' => $service->customer_id]))->assertOk()->assertSee('tagihan belum lunas');
        $this->post(route('deposits.store'), [
            'customer_id' => $service->customer_id, 'amount' => 100000, 'received_date' => '2026-11-06', 'payment_method' => 'cash',
        ])->assertSessionHasErrors('amount');
        $this->assertSame(0, CustomerDeposit::count());

        // Jalur yang benar: bayar tagihan dengan kelebihan → deposit.
        $this->post(route('billings.payments.store', $billing), [
            'amount' => 250000, 'payment_date' => '2026-11-06', 'payment_method' => 'cash', 'excess_to_deposit' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('overpayment', CustomerDeposit::sole()->source);

        // Setelah lunas, deposit biasa boleh lagi.
        $this->post(route('deposits.store'), [
            'customer_id' => $service->customer_id, 'amount' => 50000, 'received_date' => '2026-11-06', 'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, CustomerDeposit::count());
        $this->assertNull(app(DepositService::class)->arrearsBlocker($service->customer_id));
    }

    public function test_deposit_before_billing_exists_pays_billing_when_generated_and_keeps_rest_as_balance(): void
    {
        $this->travelTo('2026-10-25');
        $service = $this->activeService('2026-06-01');
        $deposit = $this->deposit($service->customer, 200000);

        $this->assertStringStartsWith('DEP2610', $deposit->deposit_number);
        $this->assertSame(0, Payment::count(), 'deposit bukan payment tagihan');
        $this->assertEquals(200000, app(DepositService::class)->balance($service->customer)['total']);

        $this->travelTo('2026-11-01');
        app(BillingService::class)->generate($this->period(2026, 11));

        $billing = Billing::sole();
        $this->assertSame(Billing::STATUS_PAID, $billing->status);
        $allocation = DepositAllocation::sole();
        $this->assertTrue($allocation->automatic);
        $this->assertEquals(150000, $allocation->amount);
        $this->assertSame(Payment::METHOD_DEPOSIT, $allocation->payment->payment_method);
        $this->assertEquals(50000, $deposit->fresh()->remainingAmount(), 'sisa tetap jadi saldo');
        $this->assertTrue(AuditLog::where('event', 'deposit.allocated')->exists());
    }

    public function test_overpayment_pays_other_unpaid_invoices_before_becoming_deposit(): void
    {
        // 1 customer = 1 layanan; tunggakan 3 periode (Sep, Okt, Nov).
        $this->travelTo('2026-11-06');
        $customer = $this->makeCustomer();
        $this->activeService('2026-06-01', null, $customer);
        [$billA, $billB, $billC] = $this->billingsFor([9, 10, 11]);

        // Form menampilkan tagihan lain yang akan ikut dilunasi.
        $this->get(route('billings.payments.create', $billA))->assertOk()
            ->assertSee('Tagihan Lain Belum Lunas')->assertSee($billB->invoice_number)->assertSee($billC->invoice_number);

        // 150.000 (A) + 150.000 (B) + 100.000 sebagian (C) = 400.000 → tidak ada deposit.
        $this->post(route('billings.payments.store', $billA), [
            'amount' => 400000, 'payment_date' => '2026-11-06', 'payment_method' => 'transfer', 'sender_bank' => 'BNI',
            'reference_number' => 'TRF-9', 'excess_to_deposit' => 1,
        ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, $billB->invoice_number));

        $this->assertSame(Billing::STATUS_PAID, $billA->fresh()->status);
        $this->assertSame(Billing::STATUS_PAID, $billB->fresh()->status);
        $this->assertEquals(50000, $billC->fresh()->outstandingAmount());
        $this->assertSame(0, CustomerDeposit::count());
        foreach ([$billA, $billB, $billC] as $billing) {
            $payment = $billing->payments()->sole();
            $this->assertSame('transfer', $payment->payment_method, 'pembayaran biasa (bukti bayar per tagihan), bukan deposit');
            $this->assertSame('TRF-9', $payment->reference_number);
        }

        // Kelebihan berikutnya: sisa C dilunasi, baru sisanya jadi deposit.
        $this->post(route('billings.payments.store', $billC), [
            'amount' => 80000, 'payment_date' => '2026-11-06', 'payment_method' => 'cash', 'excess_to_deposit' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame(Billing::STATUS_PAID, $billC->fresh()->status);
        $this->assertEquals(30000, CustomerDeposit::sole()->amount);
    }

    public function test_overpayment_leftover_needs_deposit_permission(): void
    {
        $this->travelTo('2026-11-06');
        $customer = $this->makeCustomer();
        $this->activeService('2026-06-01', null, $customer);
        [$billA] = $this->billingsFor([10, 11]);

        $role = Role::create(['name' => 'pencatat', 'guard_name' => 'web']);
        $role->givePermissionTo(['billings.view', 'payments.create']);
        $this->actingAs(User::factory()->withBillingRole('pencatat')->create());

        // Ada sisa untuk deposit → ditolak seluruhnya, tidak ada yang tersimpan.
        $this->post(route('billings.payments.store', $billA), [
            'amount' => 350000, 'payment_date' => '2026-11-06', 'payment_method' => 'cash', 'excess_to_deposit' => 1,
        ])->assertSessionHasErrors('amount');
        $this->assertSame(0, Payment::count());

        // Pas untuk dua tagihan → boleh tanpa izin deposit.
        $this->post(route('billings.payments.store', $billA), [
            'amount' => 300000, 'payment_date' => '2026-11-06', 'payment_method' => 'cash', 'excess_to_deposit' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, Billing::where('status', Billing::STATUS_PAID)->count());
    }

    public function test_one_deposit_pays_several_billings_partially_and_service_bound_deposit_stays_on_its_service(): void
    {
        $this->travelTo('2026-11-06');
        $customer = $this->makeCustomer();
        $a = $this->activeService('2026-06-01', null, $customer);
        [$billA, $billB] = $this->billingsFor([10, 11]);

        // Saldo dari kelebihan bayar (tidak terhalang tunggakan).
        $onlyA = $this->deposit($customer, 100000, $a->id, '2026-11-01', 'overpayment');
        $general = $this->deposit($customer, 120000, null, '2026-11-01', 'overpayment');

        // Saldo khusus layanan tidak dipakai untuk layanan customer lain.
        $other = $this->activeService('2026-06-01');
        $this->assertEquals(0, app(DepositService::class)->availableFor($other->customer_id, $other->id));
        $this->assertEquals(220000, app(DepositService::class)->availableFor($customer->id, $a->id));

        // Alokasi sebagian.
        $this->assertEquals(40000, app(DepositService::class)->allocate($billA, 40000));
        $this->assertSame(Billing::STATUS_UNPAID, $billA->fresh()->status);
        $this->assertEquals(110000, $billA->fresh()->outstandingAmount());

        // Sisa A: 60.000 dari deposit A lalu 50.000 dari deposit umum.
        app(DepositService::class)->allocate($billA->fresh());
        $this->assertSame(Billing::STATUS_PAID, $billA->fresh()->status);
        $this->assertEquals(0, $onlyA->fresh()->remainingAmount());
        $this->assertEquals(70000, $general->fresh()->remainingAmount());

        // Tagihan berikutnya hanya tersisa 70.000 saldo umum.
        app(DepositService::class)->allocate($billB);
        $this->assertEquals(80000, $billB->fresh()->outstandingAmount());
        $this->assertEquals(0, $general->fresh()->remainingAmount());

        $this->expectException(DomainException::class);
        app(DepositService::class)->allocate($billB->fresh());
    }

    /**
     * Generate beberapa periode berurutan; tagihan dikembalikan urut periode.
     *
     * @param  list<int>  $months  bulan di tahun 2026
     * @return list<Billing>
     */
    private function billingsFor(array $months): array
    {
        foreach ($months as $month) {
            app(BillingService::class)->generate($this->period(2026, $month));
        }

        return Billing::query()->orderBy('period_start')->get()->all();
    }

    public function test_refund_reduces_balance_and_cannot_exceed_remaining(): void
    {
        $this->travelTo('2026-11-10');
        $customer = $this->makeCustomer();
        $deposit = $this->deposit($customer, 100000);

        Storage::fake('local');
        $this->post(route('deposits.refund', $deposit), [
            'amount' => 30000, 'refund_date' => '2026-11-10', 'payment_method' => 'transfer', 'reason' => 'Pelanggan berhenti',
            'proof' => UploadedFile::fake()->create('bukti.pdf', 10, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $this->assertEquals(70000, $deposit->fresh()->remainingAmount());
        $this->assertTrue(AuditLog::where('event', 'deposit.refunded')->exists());

        try {
            app(DepositService::class)->refund($deposit->fresh(), ['amount' => 70001, 'refund_date' => '2026-11-10', 'reason' => 'x']);
            $this->fail('Refund melebihi saldo harus ditolak.');
        } catch (ValidationException) {
        }

        $this->expectException(LogicException::class);
        $deposit->refunds()->first()->delete();
    }

    public function test_overpayment_from_payment_form_becomes_deposit_and_idempotency_key_prevents_duplicates(): void
    {
        $this->travelTo('2026-11-06');
        $service = $this->activeService('2026-06-01');
        app(BillingService::class)->generate($this->period(2026, 11));
        $billing = Billing::sole();

        // Tanpa centang: nominal melebihi sisa ditolak seperti sebelumnya.
        $this->post(route('billings.payments.store', $billing), ['amount' => 200000, 'payment_date' => '2026-11-06', 'payment_method' => 'cash'])
            ->assertSessionHasErrors('amount');

        $this->post(route('billings.payments.store', $billing), [
            'amount' => 200000, 'payment_date' => '2026-11-06', 'payment_method' => 'cash', 'excess_to_deposit' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame(Billing::STATUS_PAID, $billing->fresh()->status);
        $this->assertEquals(150000, Payment::sole()->amount);
        $deposit = CustomerDeposit::sole();
        $this->assertSame('overpayment', $deposit->source);
        $this->assertTrue($deposit->is_cash);
        $this->assertEquals(50000, $deposit->amount);
        $this->assertSame($service->id, $deposit->customer_service_id);

        $again = app(DepositService::class)->record($service->customer, ['amount' => 1, 'idempotency_key' => $deposit->idempotency_key]);
        $this->assertSame($deposit->id, $again->id);
        $this->assertSame(1, CustomerDeposit::count());
    }

    public function test_deposit_pages_and_payment_report_show_cash_basis(): void
    {
        $this->travelTo('2026-11-06');
        $service = $this->activeService('2026-06-01');
        $this->deposit($service->customer, 150000, null, '2026-11-02');
        app(BillingService::class)->generate($this->period(2026, 11));

        $this->get(route('deposits.index'))->assertOk()->assertSee($service->customer->name);
        $this->get(route('deposits.create', ['customer_id' => $service->customer_id]))->assertOk();
        $this->get(route('customers.deposits', $service->customer))->assertOk()->assertSee('150.000');

        // Uang masuk November = deposit 150.000; alokasinya (non-kas) tidak dihitung lagi.
        $this->get(route('payments.report', ['start_date' => '2026-11-01', 'end_date' => '2026-11-30']))
            ->assertOk()
            ->assertViewHas('cash', fn ($cash) => $cash['deposit_received'] == 150000
                && $cash['billing_payments'] == 0
                && $cash['net'] == 150000
                && $cash['deposit_allocated'] == 150000);
    }
}
