<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\CollectionAssignment;
use App\Models\CollectionReceipt;
use App\Models\Payment;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Collection\AssignmentService;
use App\Services\Collection\CollectionPerformanceService;
use App\Services\Collection\CollectorService;
use App\Support\Permissions;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\Feature\Concerns\FakesGudang;
use Tests\TestCase;

/**
 * Revisi: pemisahan PIC kolektif vs administrator, permission pembayaran,
 * info transfer bank, verifikasi & filter rekonsiliasi.
 */
class PaymentAuthorizationTest extends TestCase
{
    use CreatesBillingData, FakesGudang, RefreshDatabase;

    private User $admin;

    /** @var list<Billing> */
    private array $billings = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConfigurationSeeder::class);
        $this->admin = User::factory()->withBillingRole(Permissions::ADMIN)->create(['name' => 'Admin Kantor']);

        for ($i = 0; $i < 6; $i++) {
            $this->makeService($this->makeCustomer(['name' => 'Pelanggan '.chr(65 + $i), 'village' => 'Kalikatir']), $this->admin);
        }
        $this->actingAs($this->admin);
        app(BillingService::class)->generate($this->makePeriod($this->admin), $this->admin->id);
        $this->billings = Billing::orderBy('id')->get()->all();
    }

    private function pay(int $i, array $data, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)->post(route('billings.payments.store', $this->billings[$i]), $data + [
            'amount' => 150000, 'payment_date' => '2026-11-20',
        ]);
    }

    private function role(string $name, array $permissions): Role
    {
        $role = Role::create(['name' => $name, 'guard_name' => 'web']);
        $role->givePermissionTo($permissions);

        return $role;
    }

    // ── Role & permission ──

    public function test_role_rules_reject_inconsistent_combinations(): void
    {
        $base = ['name' => 'campuran'];
        $this->actingAs(User::factory()->create()); // superadmin (kelola role)

        // Kolektif + pengesahan / pembayaran langsung = ditolak.
        $this->post(route('roles.store'), $base + ['permissions' => ['collection.tasks', 'collection.receive-payment', 'collection.approve-payment', 'payments.view']])
            ->assertSessionHasErrors('permissions');
        $this->post(route('roles.store'), $base + ['permissions' => ['collection.tasks', 'payments.create']])
            ->assertSessionHasErrors('permissions');
        // Ketergantungan: assign tanpa view, reconcile tanpa verify.
        $this->post(route('roles.store'), $base + ['permissions' => ['collection.assign']])->assertSessionHasErrors('permissions');
        $this->post(route('roles.store'), $base + ['permissions' => ['payments.reconcile', 'payments.view']])->assertSessionHasErrors('permissions');
        $this->assertFalse(Role::where('name', 'campuran')->exists());

        // Paket Finance & Petugas Kolektif masing-masing valid.
        $this->post(route('roles.store'), ['name' => 'finance', 'permissions' => Permissions::PACKAGES['finance']['permissions']])->assertSessionHasNoErrors();
        $this->post(route('roles.store'), ['name' => 'lapangan', 'permissions' => Permissions::PACKAGES['field_collector']['permissions']])->assertSessionHasNoErrors();

        $this->get(route('roles.create'))->assertOk()->assertSee('Paket permission')->assertSee('Finance (Verifikasi &amp; Rekonsiliasi)', false)
            ->assertSee('Atur manual (lanjutan)');
    }

    public function test_user_cannot_combine_collector_role_with_payment_authority_role(): void
    {
        $user = User::factory()->withBillingRole(Permissions::COLLECTOR)->create();
        $superadmin = User::factory()->create();

        $this->actingAs($superadmin)->put(route('users.roles.update', $user), ['roles' => [Permissions::COLLECTOR, Permissions::OPERATOR]])
            ->assertSessionHasErrors('roles');
        $this->assertSame([Permissions::COLLECTOR], $user->fresh()->getRoleNames()->all());
    }

    public function test_superadmin_and_admin_are_not_pic_and_do_not_see_my_tasks(): void
    {
        $superadmin = User::factory()->create();
        foreach ([$superadmin, $this->admin] as $user) {
            $this->actingAs($user)->get(route('billings.dashboard'))->assertOk()->assertDontSee('Tugas Saya');
            $this->actingAs($user)->get(route('collection.my.index'))->assertForbidden();
        }
        // Admin tetap bisa memonitor kolektif & pembayaran tanpa penugasan.
        $this->actingAs($this->admin)->get(route('collection.assignments.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('payments.report'))->assertOk();
        $this->assertFalse(app(AssignmentService::class)->activeCollectors()->contains('id', $this->admin->id));
    }

    public function test_finance_package_reconciles_without_being_pic_and_cannot_manage_assignments(): void
    {
        $this->role('finance', Permissions::PACKAGES['finance']['permissions']);
        $finance = User::factory()->withBillingRole('finance')->create(['name' => 'Fina']);
        $this->pay(0, ['payment_method' => 'transfer', 'sender_bank' => 'BCA', 'reference_number' => 'TRX1']);
        $this->pay(1, ['payment_method' => 'transfer', 'sender_bank' => 'BNI']);

        $this->actingAs($finance)->post(route('payments.verify-bulk'), ['payment_ids' => Payment::pluck('id')->all(), 'verification_note' => 'Mutasi 20/11'])
            ->assertSessionHas('success');
        $this->assertSame(2, Payment::whereNotNull('verified_at')->where('verified_by', $finance->id)->count());
        $this->assertTrue(AuditLog::where('event', 'payment.reconciled')->exists());
        $this->assertSame(2, AuditLog::where('event', 'payment.verified')->count());

        // Hak pengesahan/verifikasi tidak memberi hak penugasan, dan bukan PIC.
        $this->actingAs($finance)->post(route('collection.assignments.assign'), [])->assertForbidden();
        $this->actingAs($finance)->get(route('collection.my.index'))->assertForbidden();
        $this->expectException(\DomainException::class);
        app(CollectorService::class)->appoint($finance, null, null, $this->admin);
    }

    public function test_collection_admin_without_payment_permissions_cannot_verify(): void
    {
        $this->role('koordinator', Permissions::PACKAGES['collection_admin']['permissions']);
        $coordinator = User::factory()->withBillingRole('koordinator')->create();
        $this->pay(0, ['payment_method' => 'cash']);

        $this->actingAs($coordinator)->get(route('collection.assignments.index'))->assertOk();
        $this->actingAs($coordinator)->post(route('payments.verify', Payment::sole()))->assertForbidden();
        $this->actingAs($coordinator)->post(route('billings.payments.store', $this->billings[1]), ['amount' => 1, 'payment_date' => '2026-11-20'])->assertForbidden();
    }

    // ── Pembayaran & info bank ──

    public function test_cash_qris_and_bank_transfers_store_bank_info_correctly(): void
    {
        $this->pay(0, ['payment_method' => 'cash', 'sender_bank' => 'BCA'])->assertSessionHasNoErrors();
        $this->pay(1, ['payment_method' => 'qris'])->assertSessionHasNoErrors();
        $this->pay(2, ['payment_method' => 'transfer', 'sender_bank' => 'BCA', 'reference_number' => 'TRX123456789', 'transfer_date' => '2026-11-19',
            'sender_account_name' => 'Budi', 'sender_account_number' => '1234567890'])->assertSessionHasNoErrors();
        $this->pay(3, ['payment_method' => 'transfer', 'sender_bank' => 'BNI'])->assertSessionHasNoErrors(); // tanpa referensi = boleh
        $this->pay(4, ['payment_method' => 'transfer', 'sender_bank' => 'BRI', 'amount' => 50000])->assertSessionHasNoErrors(); // parsial
        $this->pay(5, ['payment_method' => 'transfer'])->assertSessionHasErrors('sender_bank');
        $this->pay(5, ['payment_method' => 'transfer', 'sender_bank' => 'OTHER'])->assertSessionHasErrors('sender_bank_name');
        $this->pay(5, ['payment_method' => 'transfer', 'sender_bank' => 'OTHER', 'sender_bank_name' => 'Bank Kalbar'])->assertSessionHasNoErrors();

        $byBilling = Payment::all()->keyBy('billing_id');
        $this->assertNull($byBilling[$this->billings[0]->id]->sender_bank, 'tunai tidak menyimpan bank');
        $this->assertNull($byBilling[$this->billings[1]->id]->sender_bank, 'QRIS tanpa bank');
        $bca = $byBilling[$this->billings[2]->id];
        $this->assertSame(['BCA', 'TRX123456789', '2026-11-19', 'Budi'], [$bca->sender_bank, $bca->reference_number, $bca->transfer_date->toDateString(), $bca->sender_account_name]);
        $this->assertSame('Bank Kalbar (lainnya)', $byBilling[$this->billings[5]->id]->bankLabel());
        $this->assertSame(Billing::STATUS_UNPAID, $this->billings[4]->fresh()->status, 'parsial tetap belum lunas');
        $this->assertSame(Billing::STATUS_PAID, $this->billings[2]->fresh()->status, 'admin mencatat langsung tanpa persetujuan');
        $this->assertSame('BCA', AuditLog::where('event', 'payment.recorded')->where('auditable_id', $bca->id)->first()->new_values['sender_bank']);

        $this->get(route('billings.show', $this->billings[2]))->assertOk()->assertSee('BCA')->assertSee('Budi')->assertSee('Admin Kantor');
    }

    public function test_admin_payment_is_not_credited_to_assigned_pic(): void
    {
        $collector = User::factory()->withoutAccess()->create(['name' => 'Rafi']);
        app(CollectorService::class)->appoint($collector, null, null, $this->admin);
        app(AssignmentService::class)->assign($this->billings[0]->billingPeriod, [$this->billings[0]->customer_id], $collector->id, null, $this->admin);

        $this->pay(0, ['payment_method' => 'transfer', 'sender_bank' => 'BCA'])->assertSessionHasNoErrors();

        $summary = app(CollectionPerformanceService::class)->collectorSummary($collector->id, $this->billings[0]->billingPeriod);
        $this->assertSame(0.0, $summary['collected']);
        $this->assertSame(150000.0, $summary['other_channels']);
    }

    public function test_collector_transfer_receipt_carries_bank_to_payment_on_approval(): void
    {
        $collector = User::factory()->withoutAccess()->create();
        app(CollectorService::class)->appoint($collector, null, null, $this->admin);
        app(AssignmentService::class)->assign($this->billings[0]->billingPeriod, [$this->billings[0]->customer_id], $collector->id, null, $this->admin);
        $task = CollectionAssignment::active()->sole();

        $this->actingAs($collector)->post(route('collection.my.report', $task), ['outcome' => 'paid', 'amount' => 150000, 'received_at' => today()->toDateString(), 'payment_method' => 'transfer'])
            ->assertSessionHasErrors('sender_bank');
        $this->actingAs($collector)->post(route('collection.my.report', $task), ['outcome' => 'paid', 'amount' => 150000, 'received_at' => today()->toDateString(),
            'payment_method' => 'transfer', 'sender_bank' => 'MANDIRI'])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->post(route('collection.receipts.approve', CollectionReceipt::sole()))->assertSessionHas('success');
        $this->assertSame('MANDIRI', Payment::sole()->sender_bank);
        $this->assertSame(150000.0, app(CollectionPerformanceService::class)->collectorSummary($collector->id, $task->period)['collected']);
    }

    public function test_verify_and_update_info_are_audited_and_update_resets_verification(): void
    {
        $this->pay(0, ['payment_method' => 'transfer', 'sender_bank' => 'BCA', 'reference_number' => 'TRX1']);
        $payment = Payment::sole();

        $this->post(route('payments.verify', $payment))->assertSessionHas('success');
        $this->assertNotNull($payment->fresh()->verified_at);
        $this->post(route('payments.unverify', $payment), [])->assertSessionHasErrors('verification_note');

        $this->put(route('payments.update', $payment), ['payment_method' => 'transfer', 'sender_bank' => 'BRI', 'reference_number' => 'TRX9'])->assertRedirect();
        $payment->refresh();
        $this->assertSame(['BRI', 'TRX9', '150000.00'], [$payment->sender_bank, $payment->reference_number, (string) $payment->amount]);
        $this->assertNull($payment->verified_at, 'info berubah → verifikasi harus diulang');
        $log = AuditLog::where('event', 'payment.updated')->sole();
        $this->assertSame('BCA', $log->old_values['sender_bank']);
        $this->assertSame('BRI', $log->new_values['sender_bank']);
        $this->assertTrue($log->new_values['verification_reset']);
    }

    // ── Filter & laporan ──

    private function seedPayments(): void
    {
        $this->pay(0, ['payment_method' => 'cash', 'payment_date' => '2026-11-01']);
        $this->pay(1, ['payment_method' => 'transfer', 'sender_bank' => 'BCA', 'reference_number' => 'TRXAAA', 'payment_date' => '2026-11-05']);
        $this->pay(2, ['payment_method' => 'transfer', 'sender_bank' => 'BCA', 'reference_number' => 'TRXBBB', 'payment_date' => '2026-11-20']);
        $this->pay(3, ['payment_method' => 'transfer', 'sender_bank' => 'BNI', 'payment_date' => '2026-11-20', 'amount' => 100000]);
        $this->pay(4, ['payment_method' => 'transfer', 'sender_bank' => 'BRI', 'payment_date' => '2026-11-21']);
        $this->pay(5, ['payment_method' => 'transfer', 'sender_bank' => 'OTHER', 'sender_bank_name' => 'Bank Kalbar', 'payment_date' => '2026-11-22']);
    }

    public function test_filters_bank_chips_and_recap_follow_active_filter(): void
    {
        $this->seedPayments();

        $all = $this->get(route('payments.report'))->assertOk();
        $all->assertViewHas('payments', fn ($p) => $p->total() === 6);
        $all->assertViewHas('bankChips', fn ($c) => $c->pluck('label')->all() === ['BCA', 'BNI', 'BRI', 'Lainnya'] && $c->firstWhere('code', 'BCA')['count'] === 2);
        $all->assertViewHas('transfer', fn ($t) => $t['count'] === 5 && $t['total'] === 700000.0 && $t['without_reference'] === 3);

        $this->get(route('payments.report', ['payment_method' => 'transfer']))->assertViewHas('payments', fn ($p) => $p->total() === 5);
        $this->get(route('payments.report', ['bank' => 'BCA']))->assertViewHas('payments', fn ($p) => $p->total() === 2)
            ->assertViewHas('transfer', fn ($t) => $t['total'] === 300000.0 && $t['per_bank']->count() === 1);
        $this->get(route('payments.report', ['bank' => 'BNI']))->assertViewHas('payments', fn ($p) => $p->total() === 1 && (float) $p->first()->amount === 100000.0);
        $this->get(route('payments.report', ['bank' => 'BRI']))->assertViewHas('payments', fn ($p) => $p->total() === 1);
        $this->get(route('payments.report', ['bank' => 'OTHER']))->assertViewHas('payments', fn ($p) => $p->total() === 1)->assertSee('Bank Kalbar');

        // Bank + rentang tanggal; chip tetap menghitung semua bank pada rentang itu.
        $this->get(route('payments.report', ['bank' => 'BCA', 'start_date' => '2026-11-10', 'end_date' => '2026-11-30']))
            ->assertViewHas('payments', fn ($p) => $p->total() === 1 && $p->first()->reference_number === 'TRXBBB')
            ->assertViewHas('bankChips', fn ($c) => $c->firstWhere('code', 'BCA')['count'] === 1);

        $this->get(route('payments.report', ['reference' => 'AAA']))->assertViewHas('payments', fn ($p) => $p->total() === 1 && $p->first()->reference_number === 'TRXAAA');
        $this->get(route('payments.report', ['search' => 'TRXBBB']))->assertViewHas('payments', fn ($p) => $p->total() === 1);
        $this->get(route('payments.report', ['search' => $this->billings[4]->invoice_number]))->assertViewHas('payments', fn ($p) => $p->total() === 1);

        Payment::where('sender_bank', 'BCA')->first()->forceFill(['verified_at' => now(), 'verified_by' => $this->admin->id])->save();
        $this->get(route('payments.report', ['verification' => 'unverified', 'payment_method' => 'transfer']))->assertViewHas('payments', fn ($p) => $p->total() === 4)
            ->assertViewHas('transfer', fn ($t) => $t['verified']['count'] === 0 && $t['unverified']['count'] === 4);
        $this->get(route('payments.report'))->assertViewHas('transfer', fn ($t) => $t['verified']['total'] === 150000.0);

        $this->assertSame(6, Payment::count(), 'filter tidak mengubah data');
    }

    public function test_pagination_keeps_filters_and_api_returns_recap(): void
    {
        $this->seedPayments();

        $this->get(route('payments.report', ['payment_method' => 'transfer', 'per_page' => 10]))->assertOk()
            ->assertViewHas('payments', fn ($p) => str_contains($p->url(2), 'payment_method=transfer'));

        // Gudang palsu: token "x" tidak pernah diterbitkan, jadi /api/auth/me menolak (401) tanpa jaringan.
        $this->fakeGudang();
        $this->withHeaders(['Authorization' => 'Bearer x'])->getJson('/api/v1/payments?bank=BCA')->assertStatus(401);
        config(['services.billing_api.key' => 'k']);
        $this->withHeaders(['X-API-Key' => 'k'])->getJson('/api/v1/payments?bank=BCA')->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('data.0.bank.code', 'BCA')
            ->assertJsonPath('meta_summary.transfer.total', 300000);
    }
}
