<?php

namespace Tests\Feature\Finance;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\CollectionAssignment;
use App\Models\CollectionReceipt;
use App\Models\CompanyBankAccount;
use App\Models\CustomerDeposit;
use App\Models\Payment;
use App\Models\User;
use App\Services\Auth\ApiAuthService;
use App\Services\Billing\BillingService;
use App\Services\Collection\AssignmentService;
use App\Services\Collection\CollectorService;
use App\Support\Permissions;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/**
 * Rekening tujuan (rekening perusahaan penerima transfer) di pencatatan pembayaran,
 * deposit, setoran kolektif, laporan & API pencocokan mutasi.
 */
class CompanyBankAccountTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    private User $admin;

    /** @var list<Billing> */
    private array $billings = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConfigurationSeeder::class);
        $this->admin = User::factory()->withBillingRole(Permissions::ADMIN)->create(['name' => 'Admin Kantor']);

        for ($i = 0; $i < 4; $i++) {
            $this->makeService($this->makeCustomer(['name' => 'Pelanggan '.chr(65 + $i)]), $this->admin);
        }
        $this->actingAs($this->admin);
        app(BillingService::class)->generate($this->makePeriod($this->admin), $this->admin->id);
        $this->billings = Billing::orderBy('id')->get()->all();
    }

    private function account(array $attrs = []): CompanyBankAccount
    {
        static $n = 0;
        $n++;

        return CompanyBankAccount::create($attrs + [
            'bank_code' => 'BCA', 'account_number' => '12345000'.$n, 'account_name' => 'PT Skytama', 'is_active' => true,
        ]);
    }

    private function pay(int $i, array $data)
    {
        return $this->post(route('billings.payments.store', $this->billings[$i]), $data + [
            'amount' => 150000, 'payment_date' => '2026-11-20',
        ]);
    }

    // ── Master rekening ──

    public function test_admin_manages_accounts_and_used_account_is_locked(): void
    {
        $this->get(route('bank-accounts.index'))->assertOk()->assertSee('Belum ada rekening aktif');

        $this->post(route('bank-accounts.store'), ['bank_code' => 'BCA', 'account_number' => '12 34', 'account_name' => 'PT Skytama', 'is_active' => 1])
            ->assertSessionHasErrors('account_number');
        $this->post(route('bank-accounts.store'), ['bank_code' => 'OTHER', 'account_number' => '777', 'account_name' => 'PT Skytama', 'is_active' => 1])
            ->assertSessionHasErrors('bank_name');
        $this->post(route('bank-accounts.store'), ['bank_code' => 'BCA', 'account_number' => '1234567890', 'account_name' => 'PT Skytama', 'label' => 'Operasional', 'is_active' => 1])
            ->assertRedirect(route('bank-accounts.index'));
        $this->post(route('bank-accounts.store'), ['bank_code' => 'BCA', 'account_number' => '1234567890', 'account_name' => 'Lain', 'is_active' => 1])
            ->assertSessionHasErrors('account_number');

        $acc = CompanyBankAccount::sole();
        $this->assertSame('BCA · 1234567890 · a.n. PT Skytama (Operasional)', $acc->displayName());
        $this->assertTrue(AuditLog::where('event', 'bank_account.created')->exists());

        // Dipakai pembayaran → nomor terkunci & tidak bisa dihapus, tetapi bisa dinonaktifkan.
        $this->pay(0, ['payment_method' => 'transfer', 'sender_bank' => 'BRI', 'destination_account_id' => $acc->id])->assertSessionHasNoErrors();
        $this->get(route('bank-accounts.edit', $acc))->assertOk()->assertSee('dikunci');
        $this->put(route('bank-accounts.update', $acc), ['bank_code' => 'BCA', 'account_number' => '999', 'account_name' => 'PT Skytama', 'is_active' => 1])
            ->assertSessionHas('error');
        $this->delete(route('bank-accounts.destroy', $acc))->assertSessionHas('error');
        $this->put(route('bank-accounts.update', $acc), ['bank_code' => 'BCA', 'account_number' => '1234567890', 'account_name' => 'PT Skytama Net', 'is_active' => 0])
            ->assertSessionHasNoErrors();
        $this->assertSame(['1234567890', 'PT Skytama Net', false], [$acc->fresh()->account_number, $acc->fresh()->account_name, $acc->fresh()->is_active]);

        // Rekening belum dipakai boleh dihapus.
        $unused = $this->account();
        $this->delete(route('bank-accounts.destroy', $unused))->assertSessionHas('success');
        $this->assertModelMissing($unused);
    }

    public function test_only_bank_accounts_manage_permission_can_open_master(): void
    {
        $operator = User::factory()->withBillingRole(Permissions::OPERATOR)->create();
        $this->actingAs($operator)->get(route('bank-accounts.index'))->assertForbidden();
        $this->actingAs($operator)->post(route('bank-accounts.store'), ['bank_code' => 'BCA', 'account_number' => '1', 'account_name' => 'X'])->assertForbidden();
    }

    // ── Pencatatan pembayaran ──

    public function test_destination_required_for_transfer_only_when_active_account_exists(): void
    {
        // Belum ada rekening aktif: transfer tetap bisa dicatat tanpa rekening tujuan.
        $this->pay(0, ['payment_method' => 'transfer', 'sender_bank' => 'BCA'])->assertSessionHasNoErrors();
        $this->assertNull(Payment::sole()->destination_account_id);

        $active = $this->account();
        $inactive = $this->account(['is_active' => false]);

        $this->get(route('billings.payments.create', $this->billings[1]))->assertOk()
            ->assertSee('Rekening tujuan')->assertSee($active->account_number)->assertDontSee($inactive->account_number);

        $this->pay(1, ['payment_method' => 'transfer', 'sender_bank' => 'BCA'])->assertSessionHasErrors('destination_account_id');
        $this->pay(1, ['payment_method' => 'transfer', 'sender_bank' => 'BCA', 'destination_account_id' => $inactive->id])->assertSessionHasErrors('destination_account_id');
        $this->pay(1, ['payment_method' => 'transfer', 'sender_bank' => 'BCA', 'destination_account_id' => $active->id, 'reference_number' => 'TRX1'])
            ->assertSessionHasNoErrors();

        // Tunai: rekening tujuan tidak wajib dan diabaikan bila terkirim.
        $this->pay(2, ['payment_method' => 'cash', 'destination_account_id' => $active->id])->assertSessionHasNoErrors();

        $byBilling = Payment::all()->keyBy('billing_id');
        $this->assertSame($active->id, $byBilling[$this->billings[1]->id]->destination_account_id);
        $this->assertNull($byBilling[$this->billings[2]->id]->destination_account_id);
        $this->assertSame($active->id, AuditLog::where('event', 'payment.recorded')->latest('id')->skip(1)->first()->new_values['destination_account_id']);

        // Nominal tagihan tidak berubah.
        foreach ($this->billings as $b) {
            $this->assertSame((string) $b->total_amount, (string) $b->fresh()->total_amount);
        }

        // Ditampilkan di detail tagihan & kwitansi.
        $payment = $byBilling[$this->billings[1]->id];
        $this->get(route('billings.show', $this->billings[1]))->assertOk()->assertSee('ke rek. BCA '.$active->account_number);
        $this->get(route('payments.receipt', $payment))->assertOk()->assertSee('Transfer Bank ke BCA '.$active->account_number);
    }

    public function test_overpayment_spreads_destination_to_other_payments_and_deposit(): void
    {
        $acc = $this->account();
        $first = $this->billings[0];
        $outstanding = $first->outstandingAmount();
        // Pelanggan A punya satu tagihan: kelebihan langsung menjadi deposit.
        $this->pay(0, ['amount' => $outstanding + 50000, 'payment_method' => 'transfer', 'sender_bank' => 'BNI',
            'destination_account_id' => $acc->id, 'excess_to_deposit' => 1])->assertSessionHasNoErrors();

        $this->assertSame($acc->id, Payment::sole()->destination_account_id);
        $deposit = CustomerDeposit::sole();
        $this->assertSame(['overpayment', $acc->id], [$deposit->source, $deposit->destination_account_id]);
    }

    public function test_update_info_keeps_current_inactive_account_but_rejects_other_inactive(): void
    {
        $old = $this->account();
        $this->pay(0, ['payment_method' => 'transfer', 'sender_bank' => 'BCA', 'destination_account_id' => $old->id]);
        $payment = Payment::sole();
        $old->update(['is_active' => false]);
        $other = $this->account(['is_active' => false]);
        $new = $this->account();

        $this->get(route('payments.edit', $payment))->assertOk()->assertSee($old->account_number.' · a.n.', false)->assertSee('nonaktif');
        $this->put(route('payments.update', $payment), ['payment_method' => 'transfer', 'sender_bank' => 'BCA', 'destination_account_id' => $other->id])
            ->assertSessionHasErrors('destination_account_id');
        $this->put(route('payments.update', $payment), ['payment_method' => 'transfer', 'sender_bank' => 'BCA', 'destination_account_id' => $old->id, 'notes' => 'cek'])
            ->assertSessionHasNoErrors();
        $this->put(route('payments.update', $payment), ['payment_method' => 'transfer', 'sender_bank' => 'BCA', 'destination_account_id' => $new->id, 'notes' => 'cek'])
            ->assertSessionHasNoErrors();
        $this->assertSame($new->id, $payment->fresh()->destination_account_id);
        $log = AuditLog::where('event', 'payment.updated')->latest('id')->first();
        $this->assertSame([$old->id, $new->id], [$log->old_values['destination_account_id'], $log->new_values['destination_account_id']]);

        // Ganti ke tunai menghapus rekening tujuan.
        $this->put(route('payments.update', $payment), ['payment_method' => 'cash', 'destination_account_id' => $new->id])->assertSessionHasNoErrors();
        $this->assertNull($payment->fresh()->destination_account_id);
    }

    public function test_manual_deposit_transfer_requires_destination(): void
    {
        $acc = $this->account();
        $customer = $this->makeCustomer(['name' => 'Tanpa Tagihan']);

        $this->post(route('deposits.store'), ['customer_id' => $customer->id, 'amount' => 100000, 'received_date' => '2026-11-20', 'payment_method' => 'transfer'])
            ->assertSessionHasErrors('destination_account_id');
        $this->post(route('deposits.store'), ['customer_id' => $customer->id, 'amount' => 100000, 'received_date' => '2026-11-20', 'payment_method' => 'transfer',
            'destination_account_id' => $acc->id])->assertSessionHasNoErrors();
        $this->post(route('deposits.store'), ['customer_id' => $customer->id, 'amount' => 20000, 'received_date' => '2026-11-20', 'payment_method' => 'cash',
            'destination_account_id' => $acc->id])->assertSessionHasNoErrors();

        $this->assertSame([$acc->id, null], CustomerDeposit::orderBy('id')->pluck('destination_account_id')->all());
    }

    public function test_collector_destination_is_optional_and_carried_on_approval(): void
    {
        $acc = $this->account();
        $collector = User::factory()->withoutAccess()->create();
        app(CollectorService::class)->appoint($collector, null, null, $this->admin);
        app(AssignmentService::class)->assign($this->billings[0]->billingPeriod, [$this->billings[0]->customer_id, $this->billings[1]->customer_id], $collector->id, null, $this->admin);
        [$taskA, $taskB] = CollectionAssignment::active()->orderBy('id')->get()->all();

        $report = ['outcome' => 'paid', 'amount' => 150000, 'received_at' => today()->toDateString(), 'payment_method' => 'transfer', 'sender_bank' => 'MANDIRI'];
        $this->actingAs($collector)->post(route('collection.my.report', $taskA), $report)->assertSessionHasNoErrors();
        $this->actingAs($collector)->post(route('collection.my.report', $taskB), $report + ['destination_account_id' => $acc->id])->assertSessionHasNoErrors();

        foreach (CollectionReceipt::orderBy('id')->get() as $receipt) {
            $this->actingAs($this->admin)->post(route('collection.receipts.approve', $receipt))->assertSessionHas('success');
        }
        $this->assertSame([null, $acc->id], Payment::orderBy('id')->pluck('destination_account_id')->all());
    }

    // ── Laporan & API ──

    public function test_report_filters_by_destination_and_recaps_per_account(): void
    {
        $a = $this->account();
        $b = $this->account(['bank_code' => 'MANDIRI']);
        $this->pay(0, ['payment_method' => 'transfer', 'sender_bank' => 'BCA', 'destination_account_id' => $a->id]);
        $this->pay(1, ['payment_method' => 'transfer', 'sender_bank' => 'BCA', 'destination_account_id' => $b->id, 'amount' => 100000]);
        $this->pay(2, ['payment_method' => 'cash']);

        $this->get(route('payments.report', ['destination_account_id' => $b->id]))->assertOk()
            ->assertViewHas('payments', fn ($p) => $p->total() === 1 && $p->first()->destination_account_id === $b->id)
            ->assertViewHas('transfer', fn ($t) => $t['per_destination']->count() === 1 && $t['per_destination'][0]['total'] === 100000.0);
        $this->get(route('payments.report'))->assertOk()
            ->assertViewHas('transfer', fn ($t) => $t['per_destination']->count() === 2);
        $this->get(route('payments.report', ['destination_account_id' => 'none']))->assertOk()
            ->assertViewHas('payments', fn ($p) => $p->total() === 0);
        $this->get(route('payments.report', ['destination_account_id' => 'abc']))->assertSessionHasErrors('destination_account_id');
    }

    public function test_api_records_with_destination_and_exposes_transfer_feed(): void
    {
        $acc = $this->account();
        $other = $this->account(['bank_code' => 'BRI']);
        config(['services.billing_api.key' => 'k']);

        // Catat lewat API (login user) — rekening tujuan wajib untuk transfer.
        $this->mock(ApiAuthService::class, fn ($m) => $m->shouldReceive('userFromToken')->andReturn($this->admin));
        $api = fn () => $this->flushHeaders()->withHeaders(['Authorization' => 'Bearer token-admin']);
        $api()->postJson('/api/v1/billings/'.$this->billings[0]->id.'/payments', ['amount' => 150000, 'payment_date' => '2026-11-20', 'payment_method' => 'transfer', 'sender_bank' => 'BCA'])
            ->assertStatus(422)->assertJsonValidationErrors('destination_account_id');
        $api()->postJson('/api/v1/billings/'.$this->billings[0]->id.'/payments', ['amount' => 150000, 'payment_date' => '2026-11-20', 'payment_method' => 'transfer',
            'sender_bank' => 'BCA', 'sender_account_number' => '555', 'reference_number' => 'TRX7', 'transfer_date' => '2026-11-19', 'destination_account_id' => $acc->id])
            ->assertCreated()->assertJsonPath('data.payment.destination_account.account_number', $acc->account_number);
        $this->pay(1, ['payment_method' => 'transfer', 'sender_bank' => 'BNI', 'destination_account_id' => $other->id, 'payment_date' => '2026-11-21']);
        $customer = $this->makeCustomer(['name' => 'Deposan']);
        $this->post(route('deposits.store'), ['customer_id' => $customer->id, 'amount' => 75000, 'received_date' => '2026-11-20', 'payment_method' => 'transfer', 'destination_account_id' => $acc->id]);

        // Daftar rekening (API key baca).
        $this->withHeaders(['X-API-Key' => 'k'])->getJson('/api/v1/bank-accounts?active=1')->assertOk()->assertJsonCount(2, 'data');

        // Feed transfer per rekening tujuan & tanggal.
        $feed = $this->withHeaders(['X-API-Key' => 'k'])->getJson('/api/v1/payments/transfers?start_date=2026-11-01&end_date=2026-11-30&destination_account_id='.$acc->id)
            ->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', '225000.00')
            ->assertJsonPath('meta.per_account.0.account_id', $acc->id)
            ->json('data');
        $payment = collect($feed)->firstWhere('type', 'payment');
        $this->assertSame(['150000.00', '2026-11-20', '2026-11-19', 'TRX7', 'BCA', '555', $acc->account_number],
            [$payment['amount'], $payment['payment_date'], $payment['transfer_date'], $payment['reference_number'], $payment['sender']['bank_code'], $payment['sender']['account_number'], $payment['destination_account']['account_number']]);
        $this->assertSame('manual', collect($feed)->firstWhere('type', 'deposit')['deposit_source']);

        $this->withHeaders(['X-API-Key' => 'k'])->getJson('/api/v1/payments/transfers?start_date=2026-11-01&end_date=2026-11-30')
            ->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('meta.count', 3);
        $this->withHeaders(['X-API-Key' => 'k'])->getJson('/api/v1/payments/transfers?start_date=2026-11-19&end_date=2026-11-19&date_field=transfer_date')
            ->assertOk()->assertJsonCount(1, 'data');
        $this->withHeaders(['X-API-Key' => 'k'])->getJson('/api/v1/payments/transfers?start_date=2026-01-01&end_date=2026-11-30')->assertStatus(422);
        $this->withHeaders(['X-API-Key' => 'k'])->getJson('/api/v1/payments/transfers')->assertStatus(422);

        // Kelola rekening lewat API: API key (baca saja) ditolak, user admin boleh.
        $this->withHeaders(['X-API-Key' => 'k'])->postJson('/api/v1/bank-accounts', ['bank_code' => 'BSI', 'account_number' => '1', 'account_name' => 'X'])->assertForbidden();
        $id = $api()->postJson('/api/v1/bank-accounts', ['bank_code' => 'BSI', 'account_number' => '888', 'account_name' => 'PT Skytama'])->assertCreated()->json('data.id');
        $api()->putJson('/api/v1/bank-accounts/'.$acc->id, ['bank_code' => 'BCA', 'account_number' => '1', 'account_name' => 'X'])->assertStatus(422);
        $api()->deleteJson('/api/v1/bank-accounts/'.$id)->assertOk();
    }
}
