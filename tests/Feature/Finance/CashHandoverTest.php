<?php

namespace Tests\Feature\Finance;

use App\Models\Billing;
use App\Models\CollectionAssignment;
use App\Models\CollectionReceipt;
use App\Models\CompanyBankAccount;
use App\Models\Customer;
use App\Models\CustomerDeposit;
use App\Models\Payment;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Cashier\CashierService;
use App\Services\Collection\FieldService;
use App\Services\Deposit\DepositService;
use App\Services\Finance\CashHandoverService;
use App\Services\Payment\PaymentCancellationService;
use App\Services\Payment\PaymentService;
use App\Support\Permissions;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Tunai tertahan di billing dan baru masuk kas finance setelah diterima admin, per hari untuk semua orang. */
class CashHandoverTest extends FinanceTestCase
{
    private const KEY = ['X-API-Key' => 'k'];

    private User $owner;

    private User $admin;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.billing_api.key' => 'k', 'services.billing_api.permissions' => 'finance.read,payments.verify,payments.create']);
        $this->travelTo('2026-11-20 03:00:00'); // 10.00 WIB
        $this->owner = User::factory()->withBillingRole(Permissions::SUPERADMIN)->create(['name' => 'Owner']);
        $this->admin = User::factory()->withBillingRole(Permissions::ADMIN)->create(['name' => 'Admin Kantor']);
        $this->operator = User::factory()->withBillingRole(Permissions::OPERATOR)->create(['name' => 'Budi Operator']);
    }

    /** @return array{0: Customer, 1: list<Billing>} */
    private function customerWithBills(int $count = 1): array
    {
        $customer = $this->makeCustomer();
        $this->activeService('2026-01-01', customer: $customer);
        for ($month = 12 - $count; $month <= 11; $month++) {
            app(BillingService::class)->generate($this->period(2026, $month));
        }

        return [$customer, Billing::where('customer_id', $customer->id)->orderBy('due_date')->get()->all()];
    }

    private function pay(User $by, float $amount = 150000, string $method = 'cash', int $bills = 1, array $data = []): Payment
    {
        [, [$billing]] = $this->customerWithBills($bills);

        return app(PaymentService::class)->recordWithExcess($billing, $data + ['amount' => $amount, 'payment_date' => '2026-11-20', 'payment_method' => $method], $by->id)['payment']->fresh();
    }

    private function rows(array $query = []): array
    {
        return $this->getJson('/api/v1/finance/uang-masuk?'.http_build_query($query), self::KEY)->assertOk()->json('data');
    }

    private function summary(string $from = '2026-11-01', string $to = '2026-11-30'): array
    {
        return $this->getJson("/api/v1/finance/ringkasan?dari={$from}&sampai={$to}", self::KEY)->assertOk()->json('data');
    }

    private function service(): CashHandoverService
    {
        return app(CashHandoverService::class);
    }

    public function test_operator_cash_reaches_finance_per_customer_payment_only_after_the_admin_ticks_it(): void
    {
        // Satu uang 350.000: dua tagihan + saldo. Semuanya menunggu bersama.
        $payment = $this->pay($this->operator, 350000, bills: 2);
        $before = $this->rows();
        $this->assertCount(3, $before);
        foreach ($before as $row) {
            $this->assertSame('belum_diterima', $row['status']);
            $this->assertNull($row['rekening_tujuan']);
            $this->assertSame('Budi Operator', $row['dicatat']['oleh']);
            $this->assertSame([], $row['perlu_dicek']);
        }
        $summary = $this->summary();
        $this->assertSame(0, $summary['uang_masuk']['jumlah']);
        $this->assertSame([['id' => $this->operator->id, 'nama' => 'Budi Operator', 'jumlah' => 350000, 'banyak' => 3]], $summary['tunai_belum_diterima']['per_orang']);
        $this->artisan('finance:cek', ['--dari' => '2026-11-01', '--sampai' => '2026-11-30'])->expectsOutputToContain('Rp 350.000 (3 baris)')->assertSuccessful();
        $this->assertSame(Billing::STATUS_PAID, $payment->billing->status, 'pelanggan tetap lunas');

        // Diserahkan 22 Nov pukul 00.30 WIB (server masih tanggal 21).
        $this->travelTo('2026-11-21 17:30:00');
        $group = $this->service()->pending()->sole();
        $this->assertSame([['Budi Operator'], '2026-11-20', 2, 3, 350000.0], [$group['people']->pluck('name')->all(), $group['date'], $group['days'], $group['count'], $group['total']]);
        $this->actingAs($this->admin)->post(route('cash-handover.receive'), ['transaksi' => $group['keys']])->assertSessionHas('success');

        $after = $this->rows(['diubah_sejak' => '2026-11-22T00:29:00+07:00']);
        $this->assertSame(array_column($before, 'id'), array_column($after, 'id'), 'tetap satu baris per pembayaran, id sama');
        $this->assertSame(array_column($before, 'jumlah'), array_column($after, 'jumlah'));
        foreach ($after as $row) {
            $this->assertSame(['dikonfirmasi', '2026-11-22', 'Cash Finance', 'Admin Kantor'],
                [$row['status'], $row['tanggal_bayar'], $row['rekening_tujuan']['nama'], $row['diverifikasi']['oleh']]);
        }
        $this->assertCount(3, $this->rows());
        $this->assertSame([], $this->rows(['sampai' => '2026-11-21']));
        $this->assertSame([350000, 0], [$this->summary('2026-11-22', '2026-11-22')['uang_masuk']['jumlah'], $this->summary()['tunai_belum_diterima']['jumlah']]);
        $this->assertSame('2026-11-20', $payment->fresh()->payment_date->toDateString(), 'tanggal bayar di billing tidak berubah');
        $this->assertDatabaseHas('audit_logs', ['event' => 'payment.verified', 'user_id' => $this->admin->id]);
    }

    public function test_every_way_of_taking_cash_is_held_by_its_receiver_except_admins(): void
    {
        $cashier = User::factory()->withBillingRole(Permissions::CASHIER)->create(['name' => 'Kasir']);
        [$customer, [$bill]] = $this->customerWithBills();
        app(CashierService::class)->pay($customer, [$bill->id], 200000, true, $cashier);
        $this->assertSame([$cashier->id], Payment::pluck('cash_holder_id')->unique()->all());
        $this->assertSame($cashier->id, CustomerDeposit::sole()->cash_holder_id);

        $this->assertSame($this->owner->id, $this->pay($this->owner)->cash_holder_id);
        $this->assertNull($this->pay($this->admin)->cash_holder_id);

        // Setoran kolektor: tanggungan yang mengesahkan.
        foreach ([[$this->operator, $this->operator->id], [$this->admin, null]] as [$approver, $holder]) {
            [, [$billing]] = $this->customerWithBills();
            $collector = $this->makeUser();
            $assignment = CollectionAssignment::query()->forceCreate(['billing_period_id' => $billing->billing_period_id, 'customer_id' => $billing->customer_id, 'collector_user_id' => $collector->id, 'source' => 'manual', 'assigned_at' => now()]);
            $receipt = CollectionReceipt::create(['billing_id' => $billing->id, 'collector_user_id' => $collector->id, 'amount' => 150000, 'received_at' => '2026-11-15', 'payment_method' => 'cash', 'status' => 'pending', 'assignment_id' => $assignment->id]);
            app(FieldService::class)->approve($receipt, $approver);
            $this->assertSame($holder, $billing->payments()->sole()->cash_holder_id);
        }

        // Bukan tunai, atau saldo nontunai: tidak dipegang siapa pun.
        $bank = CompanyBankAccount::create(['bank_code' => 'BCA', 'account_number' => '1', 'account_name' => 'PT', 'is_active' => true]);
        $this->assertNull($this->pay($this->operator, 150000, 'transfer', data: ['destination_account_id' => $bank->id])->cash_holder_id);
        $free = app(DepositService::class)->record($this->makeCustomer(), ['amount' => 1000, 'payment_method' => 'cash', 'is_cash' => false, 'source' => 'revenue_share'], $this->operator->id);
        $this->assertNull($free->cash_holder_id);
    }

    public function test_only_an_admin_can_tick_cash_through_any_door(): void
    {
        $payment = $this->pay($this->operator);
        $key = CashHandoverService::key($payment);
        $cashier = User::factory()->withBillingRole(Permissions::CASHIER)->create();

        foreach ([$this->operator, $cashier, $this->owner] as $user) {
            $this->actingAs($user);
            $this->post(route('cash-handover.receive'), ['transaksi' => $key])->assertSessionHas('error');
        }
        $this->actingAs($this->owner);
        $this->post(route('payments.verify', $payment))->assertSessionHas('error');
        $this->post(route('payments.verify-bulk'), ['payment_ids' => [$payment->id]])->assertSessionHas('error');
        $this->app['auth']->forgetGuards();
        $this->postJson("/api/v1/payments/{$payment->id}/verify", [], self::KEY)->assertForbidden();
        $this->assertTrue($payment->fresh()->isCashPending());

        // Centang di halaman tagihan artinya sama.
        $this->actingAs($this->admin)->post(route('payments.verify', $payment))->assertSessionHas('success');
        $this->assertSame(['dikonfirmasi'], array_column($this->rows(), 'status'));

        // Transfer tetap boleh diverifikasi owner seperti sebelumnya.
        $transfer = $this->pay($this->operator, 150000, 'transfer');
        $this->actingAs($this->owner)->post(route('payments.verify', $transfer))->assertSessionHas('success');
        $this->assertTrue($transfer->fresh()->isVerified());
    }

    public function test_one_button_receives_a_day_for_everyone_or_several_days_at_once(): void
    {
        $sari = User::factory()->withBillingRole(Permissions::CASHIER)->create(['name' => 'Sari Kasir']);
        $this->pay($this->operator, 200000);
        $this->pay($sari);
        $this->pay($this->owner);
        $this->travelTo('2026-11-20 17:30:00'); // 21 Nov 00.30 WIB: sudah hari berikutnya
        $this->pay($sari, 100000);
        $this->travelTo('2026-11-23 03:00:00');
        $this->pay($this->operator, 50000);

        $days = $this->service()->pending();
        $this->assertSame([['2026-11-20', 500000.0], ['2026-11-21', 100000.0], ['2026-11-23', 50000.0]], $days->map(fn ($d) => [$d['date'], $d['total']])->all());
        $this->assertSame([['Budi Operator', 2, 200000.0], ['Owner', 1, 150000.0], ['Sari Kasir', 1, 150000.0]],
            $days[0]['people']->map(fn ($p) => [$p['name'], $p['count'], $p['total']])->all());

        // Satu hari saja: hari lain tetap menunggu.
        $this->actingAs($this->admin)->post(route('cash-handover.receive'), ['transaksi' => $days[1]['keys']])->assertSessionHas('success');
        $this->assertSame(['2026-11-20', '2026-11-23'], $this->service()->pending()->pluck('date')->all());

        // Admin habis libur: tombol "Terima semua" membawa persis semua hari yang tampil.
        $all = $this->service()->pending()->pluck('keys')->implode(',');
        $this->get(route('cash-handover.index'))->assertOk()->assertSee('Terima semua (2 hari)')->assertSee('value="'.$all.'"', false);
        $this->post(route('cash-handover.receive'), ['transaksi' => $all])->assertSessionHas('success');
        $this->assertCount(0, $this->service()->pending());
        $this->assertSame(650000, $this->summary('2026-11-23', '2026-11-23')['uang_masuk']['jumlah']);

        // Riwayat tetap per hari, jadi satu hari bisa dibatalkan tanpa mengganggu hari lain.
        $received = $this->service()->received();
        $this->assertSame(['2026-11-23', '2026-11-21', '2026-11-20'], $received->pluck('date')->all());
        $this->service()->undo($received[2]['keys'], $this->admin, 'Uangnya belum ada');
        $this->assertSame(['2026-11-20'], $this->service()->pending()->pluck('date')->all());
    }

    public function test_only_what_the_admin_saw_is_received_and_never_twice(): void
    {
        $seen = CashHandoverService::key($this->pay($this->operator));
        $later = $this->pay($this->operator);
        $this->service()->receive($seen, $this->admin);
        $this->assertTrue($later->isCashPending());

        $keys = $seen.','.CashHandoverService::key($later);
        foreach ([$seen, $keys, 'bayar-99999', '', 'x', 'bayar-1;drop'] as $bad) {
            try {
                $this->service()->receive($bad, $this->admin);
                $this->fail('Seharusnya ditolak: '.$bad);
            } catch (DomainException) {
                $this->assertTrue($later->fresh()->isCashPending());
            }
        }
        // Tunai admin & data lama (tanpa pemegang) tidak bisa ikut diterima lewat sini.
        $own = $this->pay($this->admin);
        $this->expectException(DomainException::class);
        $this->service()->receive(CashHandoverService::key($own), $this->admin);
    }

    public function test_a_wrong_tick_can_be_undone_with_a_reason(): void
    {
        $this->pay($this->operator, 200000);
        $keys = $this->service()->pending()->sole()['keys'];
        $this->service()->receive($keys, $this->admin);

        $this->actingAs($this->admin)->post(route('cash-handover.undo'), ['transaksi' => $keys])->assertSessionHasErrors('alasan');
        $this->actingAs($this->owner)->post(route('cash-handover.undo'), ['transaksi' => $keys, 'alasan' => 'x'])->assertSessionHas('error');
        $this->actingAs($this->admin)->post(route('cash-handover.undo'), ['transaksi' => $keys, 'alasan' => 'Uangnya belum ada'])->assertSessionHas('success');

        $this->assertSame(['belum_diterima'], array_values(array_unique(array_column($this->rows(), 'status'))));
        $this->assertSame(['2026-11-20'], array_values(array_unique(array_column($this->rows(), 'tanggal_bayar'))));
        $this->assertSame($keys, $this->service()->pending()->sole()['keys']);
        $this->assertSame('Uangnya belum ada', Payment::sole()->verification_note);
    }

    public function test_changing_or_cancelling_a_payment_keeps_the_list_right(): void
    {
        $payments = app(PaymentService::class);
        $payment = $this->pay($this->operator);

        $payments->updateInfo($payment, ['payment_method' => 'transfer'], $this->admin);
        $this->assertNull($payment->fresh()->cash_holder_id);
        $this->assertCount(0, $this->service()->pending());

        $payments->updateInfo($payment, ['payment_method' => 'cash'], $this->admin);
        $this->assertSame($this->operator->id, $payment->fresh()->cash_holder_id, 'tanggungan yang mencatat, bukan yang mengubah');

        // Sudah diterima: mengubah catatan tidak membuka centangnya, mengubah metode membukanya.
        $this->service()->receive(CashHandoverService::key($payment), $this->admin);
        $payments->updateInfo($payment, ['payment_method' => 'cash', 'notes' => 'dicek'], $this->admin);
        $this->assertTrue($payment->fresh()->isVerified());
        $payments->updateInfo($payment, ['payment_method' => 'transfer'], $this->admin);
        $this->assertSame([null, null, null], [$payment->fresh()->verified_at, $payment->fresh()->cash_received_date, $payment->fresh()->cash_holder_id]);

        // Dibatalkan sebelum & sesudah diterima: tepat satu baris, tanggal sama seperti terakhir dikirim.
        foreach ([false, true] as $received) {
            $money = $this->pay($this->operator);
            if ($received) {
                $this->travelTo('2026-11-23 03:00:00');
                $this->service()->receive(CashHandoverService::key($money), $this->admin);
            }
            $date = $received ? '2026-11-23' : '2026-11-20';
            app(PaymentCancellationService::class)->request($money->fresh(), 'Salah catat', $this->admin);
            $row = collect($this->rows(['dari' => $date, 'sampai' => $date]))->where('id', 'bayar-'.$money->id)->sole();
            $this->assertSame(['dibatalkan', $date], [$row['status'], $row['tanggal_bayar']]);
            $this->assertCount(0, $this->service()->pending());
        }
    }

    public function test_page_shows_everyone_to_admin_and_owner_but_only_their_own_to_others(): void
    {
        $other = User::factory()->withBillingRole(Permissions::OPERATOR)->create(['name' => 'Sari Operator']);
        $this->pay($this->operator, 200000);
        $this->pay($other);
        $this->pay($this->admin);
        $this->travelTo('2026-11-23 03:00:00');

        $this->actingAs($this->admin)->get(route('cash-handover.index'))->assertOk()
            ->assertSee('Budi Operator')->assertSee('Sari Operator')->assertSee('Sudah 3 hari')->assertSee('Rp 200.000')->assertSee('Terima<', false)->assertSee('Admin Kantor')->assertDontSee('Terima semua');
        $this->actingAs($this->owner)->get(route('cash-handover.index'))->assertOk()->assertSee('Budi Operator')->assertDontSee('name="transaksi"', false);
        $this->actingAs($this->operator)->get(route('cash-handover.index'))->assertOk()
            ->assertSee('Tunai yang Anda catat')->assertDontSee('Sari Operator')->assertDontSee('name="transaksi"', false);
        $this->actingAs(User::factory()->withBillingRole(Permissions::COLLECTOR)->create())->get(route('cash-handover.index'))->assertForbidden();

        $billing = Payment::where('cash_holder_id', $this->operator->id)->first()->billing;
        $this->actingAs($this->admin)->get(route('billings.show', $billing))->assertOk()->assertSee('belum diterima finance');
        $this->get(route('payments.report', ['start_date' => '2026-11-01', 'end_date' => '2026-11-30']))->assertOk();
        $this->service()->receive($this->service()->pending()->pluck('keys')->implode(','), $this->admin);
        $this->get(route('cash-handover.index', ['tab' => 'diterima']))->assertOk()->assertSee('Budi Operator')->assertSee('oleh Admin Kantor')->assertSee('Batalkan penerimaan');
    }

    public function test_money_recorded_before_this_feature_is_untouched(): void
    {
        $payment = $this->pay($this->operator);
        DB::table('payments')->where('id', $payment->id)->update(['cash_holder_id' => null]);

        $this->assertCount(0, $this->service()->pending());
        $row = $this->rows()[0];
        $this->assertSame(['dikonfirmasi', '2026-11-20', 'Cash Finance'], [$row['status'], $row['tanggal_bayar'], $row['rekening_tujuan']['nama']]);
    }
}
