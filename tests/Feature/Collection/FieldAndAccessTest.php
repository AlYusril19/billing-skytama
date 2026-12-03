<?php

namespace Tests\Feature\Collection;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\CollectionAssignment;
use App\Models\CollectionReceipt;
use App\Models\CollectionTarget;
use App\Models\CollectionTeam;
use App\Models\CollectionVisit;
use App\Models\Collector;
use App\Models\CollectorTarget;
use App\Models\CustomerService;
use App\Models\Payment;
use App\Models\User;
use App\Services\Collection\CollectionPerformanceService;
use App\Services\Collection\CollectorService;
use App\Services\Configuration\ConfigurationService;
use App\Support\Permissions;
use App\Support\Terbilang;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

/** Kunjungan, setoran + approval, target, isolasi akses, API. */
class FieldAndAccessTest extends CollectionTestCase
{
    private User $budi;

    private CollectionAssignment $task;

    private Billing $billing;

    protected function setUp(): void
    {
        parent::setUp();

        $customer = $this->customerIn('Kalikatir');
        $this->generateBillings($this->nov);
        $this->budi = $this->collector('Budi');
        $this->assignments()->assign($this->nov, [$customer->id], $this->budi->id, null, $this->admin);
        $this->task = CollectionAssignment::active()->sole();
        $this->billing = $this->billingOf($customer, $this->nov);
    }

    /** Laporan cepat "Bayar" (alasan diisi untuk kasus bayar sebagian). */
    private function receipt(float $amount, ?User $as = null, array $extra = [])
    {
        return $this->actingAs($as ?? $this->budi)->post(route('collection.my.report', $this->task), array_merge([
            'outcome' => 'paid', 'amount' => $amount, 'received_at' => today()->toDateString(), 'payment_method' => 'cash',
            'reason' => 'Sisanya menyusul',
        ], $extra));
    }

    private function notPaid(string $status, array $extra = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->budi)->post(route('collection.my.report', $this->task), array_merge([
            'outcome' => 'not_paid', 'status' => $status,
        ], $extra));
    }

    public function test_gudang_user_appointed_gets_limited_kolektif_role(): void
    {
        $this->assertTrue($this->budi->hasRole(Permissions::COLLECTOR));
        $this->assertSame('staff', $this->budi->role);
        $this->assertTrue($this->budi->can('collection.tasks'));
        $this->assertFalse($this->budi->can('customers.view'));
        $this->assertFalse($this->budi->can('billings.view'));
        $this->assertFalse($this->budi->can('collection.approve-payment'));

        $this->actingAs($this->budi)->get(route('billings.dashboard'))->assertRedirect(route('collection.my.index'));
        $this->actingAs($this->budi)->get(route('customers.index'))->assertForbidden();
        $this->actingAs($this->budi)->get(route('collection.assignments.index'))->assertForbidden();
        $this->actingAs($this->budi)->get(route('collection.my.index'))->assertOk()->assertSee($this->task->customer->name);
    }

    public function test_visit_does_not_change_billing_or_service_status(): void
    {
        $this->notPaid('unable')->assertSessionHasErrors('reason');
        $this->notPaid('collected')->assertSessionHasErrors('status'); // "berhasil ditagih" hanya lewat pilihan Bayar
        $this->notPaid('extension', ['reason' => 'Menunggu gajian', 'promised_date' => today()->addDays(5)->toDateString()])->assertSessionHas('success');
        $this->notPaid('not_home')->assertSessionHas('success');

        $this->assertSame('not_home', $this->task->fresh()->last_visit_status);
        $this->assertSame(2, $this->task->visits()->count());
        $this->assertSame(0, CollectionReceipt::count());
        $this->assertSame(Billing::STATUS_UNPAID, $this->billing->fresh()->status);
        $this->assertSame('active', CustomerService::find($this->billing->customer_service_id)->status);
        $this->assertSame(0, Payment::count());
    }

    public function test_receipt_needs_approval_then_uses_existing_payment_flow(): void
    {
        Storage::fake('local');
        $this->receipt(100000, null, [
            'proof' => UploadedFile::fake()->createWithContent('bukti.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==')),
        ])->assertRedirect()->assertSessionHas('success');

        $receipt = CollectionReceipt::sole();
        $this->assertSame('pending', $receipt->status);
        $this->assertSame(0, Payment::count());
        $this->assertSame(Billing::STATUS_UNPAID, $this->billing->fresh()->status);
        Storage::disk('local')->assertExists($receipt->proof_path);

        // Petugas tidak bisa mengesahkan (permission) dan bukti hanya untuk yang berhak.
        $this->actingAs($this->budi)->post(route('collection.receipts.approve', $receipt))->assertForbidden();
        $this->actingAs($this->budi)->get(route('collection.receipts.proof', $receipt))->assertOk();
        $this->actingAs($this->collector('Lain'))->get(route('collection.receipts.proof', $receipt))->assertForbidden();

        $this->actingAs($this->admin)->post(route('collection.receipts.approve', $receipt))->assertSessionHas('success');
        $receipt->refresh();
        $this->assertSame('approved', $receipt->status);
        $payment = Payment::sole();
        $this->assertSame($payment->id, $receipt->payment_id);
        $this->assertSame('100000.00', (string) $payment->amount);
        $this->assertSame($this->admin->id, $payment->created_by);

        // Disahkan dua kali → ditolak, tidak ada pembayaran ganda.
        $this->actingAs($this->admin)->post(route('collection.receipts.approve', $receipt))->assertSessionHas('error');
        $this->assertSame(1, Payment::count());

        // Sisa dilunasi → billing lunas, pencapaian petugas 100%.
        $this->receipt(50000);
        $this->actingAs($this->admin)->post(route('collection.receipts.approve', CollectionReceipt::where('status', 'pending')->sole()));
        $this->assertSame(Billing::STATUS_PAID, $this->billing->fresh()->status);
        $summary = app(CollectionPerformanceService::class)->collectorSummary($this->budi->id, $this->nov);
        $this->assertSame(150000.0, $summary['collected']);
        $this->assertSame(100.0, $summary['percentage']);
        $this->assertSame(1, $summary['paid_customers']);
        $this->assertTrue($summary['target']['target_2']['achieved']);

        $this->assertTrue(AuditLog::where('module', 'collection')->where('auditable_type', CollectionReceipt::class)->exists());
        $this->assertTrue(AuditLog::where('event', 'payment.recorded')->exists());
    }

    public function test_full_payment_is_marked_paid_and_kwitansi_says_received_by_collector(): void
    {
        $this->receipt(150000, null, ['reason' => ''])
            ->assertSessionHasNoErrors();

        $visit = CollectionVisit::sole();
        $this->assertSame('collected', $visit->status);
        $this->assertStringStartsWith('Sudah dikunjungi dan bayar lunas', $visit->notes);
        $this->assertNull($visit->reason);
        $this->assertMatchesRegularExpression('/^KW-\d{8}-\d{6}$/', $visit->receipt_number);
        $this->assertSame($visit->id, CollectionReceipt::sole()->visit_id);
        $this->assertSame(Billing::STATUS_UNPAID, $this->billing->fresh()->status, 'baru lunas setelah disahkan');

        $this->actingAs($this->budi)->get(route('collection.kwitansi', $visit))->assertOk()
            ->assertSee('KWITANSI')->assertSee($visit->receipt_number)->assertSee('Diterima oleh')->assertSee('Budi')
            ->assertSee('LUNAS')->assertSee('Seratus lima puluh ribu rupiah')->assertSee($this->task->customer->name);
        $this->actingAs($this->collector('Lain'))->get(route('collection.kwitansi', $visit))->assertForbidden();
        $this->actingAs($this->admin)->get(route('collection.kwitansi', $visit))->assertOk();

        // Form tidak lagi meminta nomor referensi kwitansi.
        $this->actingAs($this->budi)->get(route('collection.my.show', $this->task))->assertOk()->assertDontSee('name="reference_number"', false);
    }

    public function test_collector_can_reprint_kwitansi_from_history_and_reprints_are_logged(): void
    {
        $this->receipt(150000, null, ['reason' => '']);
        $visit = CollectionVisit::sole();

        // Cetak pertama (setelah simpan) bukan cetak ulang.
        $this->actingAs($this->budi)->get(route('collection.kwitansi', ['visit' => $visit, 'cetak' => 1]))->assertOk()->assertDontSee('CETAK ULANG');

        $this->actingAs($this->budi)->get(route('collection.my.history'))->assertOk()
            ->assertSee($visit->receipt_number)->assertSee('Cetak ulang')
            ->assertSee(route('collection.kwitansi', ['visit' => $visit, 'ulang' => 1]), false);

        $this->actingAs($this->budi)->get(route('collection.kwitansi', ['visit' => $visit, 'ulang' => 1]))->assertOk()
            ->assertSee('CETAK ULANG ke-1')->assertSee('Diterima oleh')->assertSee('Budi');
        $this->actingAs($this->budi)->get(route('collection.kwitansi', ['visit' => $visit, 'ulang' => 1]))->assertOk()
            ->assertSee('CETAK ULANG ke-2');

        $this->assertSame(2, AuditLog::where('event', 'collection.kwitansi_reprinted')->where('auditable_id', $visit->id)->count());
        $this->assertSame($this->budi->id, AuditLog::where('event', 'collection.kwitansi_reprinted')->value('user_id'));

        // Petugas lain tetap tidak bisa membuka / mencetak ulang.
        $this->actingAs($this->collector('Lain'))->get(route('collection.kwitansi', ['visit' => $visit, 'ulang' => 1]))->assertForbidden();
        $this->assertSame(2, AuditLog::where('event', 'collection.kwitansi_reprinted')->count());

        // Ke-3 masih boleh, ke-4 harus minta persetujuan admin.
        $this->actingAs($this->budi)->get(route('collection.kwitansi', ['visit' => $visit, 'ulang' => 1]))->assertSee('CETAK ULANG ke-3');
        $this->actingAs($this->budi)->get(route('collection.kwitansi', ['visit' => $visit, 'ulang' => 1]))->assertOk()
            ->assertSee('Cetak ulang perlu persetujuan admin')->assertDontSee('CETAK ULANG ke-4');
        $this->assertSame(3, AuditLog::where('event', 'collection.kwitansi_reprinted')->count());
    }

    public function test_collector_kwitansi_from_previous_day_needs_admin_approval(): void
    {
        $this->receipt(150000, null, ['reason' => '']);
        $visit = CollectionVisit::sole();
        $this->actingAs($this->budi)->get(route('collection.kwitansi', ['visit' => $visit, 'cetak' => 1]))->assertOk();

        $this->travel(1)->days();
        $this->actingAs($this->budi)->get(route('collection.kwitansi', ['visit' => $visit, 'ulang' => 1]))
            ->assertSee('sebelum hari ini');
        $this->post(route('receipts.reprint-requests.store'), ['type' => 'kolektif', 'id' => $visit->id, 'reason' => 'Pelanggan minta salinan'])
            ->assertSessionHas('success');

        $request = \App\Models\ReceiptReprintRequest::sole();
        $this->actingAs($this->admin)->post(route('receipts.reprint-requests.approve', $request))->assertSessionHas('success');

        $this->actingAs($this->budi)->get(route('collection.kwitansi', ['visit' => $visit, 'ulang' => 1]))->assertSee('CETAK ULANG ke-1');
        $this->assertSame('used', $request->fresh()->status);
        // Persetujuan hanya untuk satu kali cetak.
        $this->get(route('collection.kwitansi', ['visit' => $visit, 'ulang' => 1]))->assertSee('Cetak ulang perlu persetujuan admin');
        // Admin selalu boleh.
        $this->actingAs($this->admin)->get(route('collection.kwitansi', ['visit' => $visit, 'ulang' => 1]))->assertSee('CETAK ULANG ke-2');
    }

    public function test_kwitansi_lists_unpaid_billings_net_of_pending_collector_receipts(): void
    {
        $dec = $this->decPeriod();
        $this->generateBillings($dec);
        $this->assignments()->assign($dec, [$this->task->customer_id], $this->budi->id, null, $this->admin);
        $this->task = CollectionAssignment::active()->sole();
        $decBill = $this->billingOf($this->task->customer, $dec);

        // Bayar 200.000: Nov lunas (masih menunggu persetujuan), Des sisa 100.000.
        $this->receipt(200000)->assertSessionHasNoErrors();
        $visit = CollectionVisit::sole();

        $this->actingAs($this->budi)->get(route('collection.kwitansi', $visit))->assertOk()
            ->assertSee('Tagihan belum dibayar')
            ->assertSee($decBill->invoice_number)
            ->assertDontSee($this->billing->invoice_number.' ', false) // Nov sudah dibayar ke petugas
            ->assertSee('Total belum dibayar')->assertSee('Rp100.000');

        // Sisa dibayar → tidak ada tunggakan lagi walau belum disahkan admin.
        $this->receipt(100000, null, ['reason' => ''])->assertSessionHasNoErrors();
        $this->actingAs($this->budi)->get(route('collection.kwitansi', CollectionVisit::latest('id')->first()))->assertOk()
            ->assertDontSee('Tagihan belum dibayar')->assertSee('Tidak ada tagihan lain yang belum dibayar');
    }

    public function test_partial_payment_requires_reason_and_spreads_over_oldest_billings(): void
    {
        $this->receipt(100000, null, ['reason' => ''])->assertSessionHasErrors('reason');
        $this->assertSame(0, CollectionReceipt::count());

        // Tambah tagihan Desember: tugas periode Desember mencakup 2 tagihan (Nov + Des).
        $dec = $this->decPeriod();
        $this->generateBillings($dec);
        $this->assignments()->assign($dec, [$this->task->customer_id], $this->budi->id, null, $this->admin);
        $this->task = CollectionAssignment::active()->sole();

        $this->receipt(200000, null, ['reason' => 'Uang baru cukup segini'])->assertSessionHasNoErrors();
        $visit = CollectionVisit::latest('id')->first();
        $this->assertSame('partial', $visit->status);
        $this->assertSame('Uang baru cukup segini', $visit->reason);
        $this->assertSame(
            [[$this->billing->id, '150000.00'], [$this->billingOf($this->task->customer, $dec)->id, '50000.00']],
            CollectionReceipt::orderBy('id')->get()->map(fn ($r) => [$r->billing_id, (string) $r->amount])->all()
        );

        // Sisa 100.000 dibayar → lunas.
        $this->receipt(100000, null, ['reason' => ''])->assertSessionHasNoErrors();
        $this->assertSame('collected', $this->task->fresh()->last_visit_status);
        $this->assertSame(3, CollectionReceipt::count());
    }

    public function test_terbilang(): void
    {
        $this->assertSame('Seratus lima puluh ribu rupiah', Terbilang::rupiah(150000));
        $this->assertSame('Satu juta dua ratus tiga puluh empat ribu lima ratus enam puluh tujuh rupiah', Terbilang::rupiah(1234567));
        $this->assertSame('Sebelas ribu rupiah', Terbilang::rupiah(11000));
    }

    public function test_receipts_cannot_exceed_outstanding_including_pending(): void
    {
        $this->receipt(150001)->assertSessionHasErrors('amount');
        $this->receipt(100000)->assertSessionHas('success');
        $this->receipt(60000)->assertSessionHasErrors('amount'); // 100.000 sudah pending
        $this->receipt(50000)->assertSessionHas('success');
        $this->assertSame(2, CollectionReceipt::count());
    }

    public function test_collector_cannot_approve_own_receipt_and_rejection_keeps_billing(): void
    {
        $this->budi->givePermissionTo('collection.approve-payment');
        $this->receipt(50000);
        $receipt = CollectionReceipt::sole();

        $this->actingAs($this->budi)->post(route('collection.receipts.approve', $receipt))->assertSessionHas('error');
        $this->actingAs($this->admin)->post(route('collection.receipts.reject', $receipt), [])->assertSessionHasErrors('review_note');
        $this->actingAs($this->admin)->post(route('collection.receipts.reject', $receipt), ['review_note' => 'Uang belum disetor'])->assertSessionHas('success');

        $this->assertSame('rejected', $receipt->fresh()->status);
        $this->assertSame(0, Payment::count());
        $this->assertSame(0.0, app(CollectionPerformanceService::class)->collectorSummary($this->budi->id, $this->nov)['collected']);
    }

    public function test_collectors_are_isolated_from_each_other(): void
    {
        $sari = $this->collector('Sari');

        $this->actingAs($sari)->get(route('collection.my.show', $this->task))->assertForbidden();
        $this->notPaid('visited', [], $sari)->assertForbidden();
        $this->receipt(1000, $sari)->assertForbidden();
        $this->actingAs($sari)->get(route('collection.my.index'))->assertOk()->assertDontSee($this->task->customer->name);
        $this->assertSame(0, CollectionReceipt::count());
    }

    public function test_moved_task_is_no_longer_editable_by_previous_collector(): void
    {
        $sari = $this->collector('Sari');
        $this->assignments()->move($this->task, $sari->id, null, $this->admin);

        $this->notPaid('visited')->assertSessionHas('error');
        $this->actingAs($this->budi)->get(route('collection.my.index'))->assertDontSee($this->task->customer->name);
    }

    public function test_user_without_permission_cannot_open_collection_pages(): void
    {
        $operator = User::factory()->withBillingRole(Permissions::OPERATOR)->create();
        foreach (['collection.assignments.index', 'collection.villages.index', 'collection.reports.index', 'collection.my.index'] as $route) {
            $this->actingAs($operator)->get(route($route))->assertForbidden();
        }
        // Operator boleh membuka Pengesahan Setoran (mengesahkan setoran petugas).
        $this->actingAs($operator)->get(route('collection.receipts.index'))->assertOk();
        $this->actingAs($operator)->post(route('collection.assignments.assign'), [])->assertForbidden();

        // Hanya punya hak "assign" tidak boleh memindahkan pelanggan milik petugas lain.
        $role = Role::create(['name' => 'koordinator', 'guard_name' => 'web']);
        $role->givePermissionTo('collection.view', 'collection.assign');
        $coordinator = User::factory()->withBillingRole('koordinator')->create();
        $sari = $this->collector('Sari');
        $this->actingAs($coordinator)->post(route('collection.assignments.assign'), [
            'billing_period_id' => $this->nov->id, 'customer_ids' => [$this->task->customer_id], 'collector_user_id' => $sari->id,
        ])->assertForbidden();
    }

    public function test_collector_and_team_targets_without_touching_company_target(): void
    {
        $team = CollectionTeam::create(['name' => 'Tim Utara']);
        app(CollectorService::class)->update(Collector::where('user_id', $this->budi->id)->sole(), $team->id, null, $this->admin);
        $performance = app(CollectionPerformanceService::class);
        $companyBefore = CollectionTarget::all()->toArray();

        $this->assertSame('company', $performance->targetFor($this->nov, $this->budi->id, $team->id)['source']);

        $this->actingAs($this->admin)->put(route('collection.targets.update', $this->nov), ['scope' => 'team', 'team_id' => $team->id, 'target_1' => 80, 'target_2' => 90])->assertSessionHas('success');
        $this->assertSame(['target_1' => 80.0, 'target_2' => 90.0, 'source' => 'team'], $performance->targetFor($this->nov, $this->budi->id, $team->id));

        $this->actingAs($this->admin)->put(route('collection.targets.update', $this->nov), ['scope' => 'collector', 'user_id' => $this->budi->id, 'target_1' => 70, 'target_2' => 85]);
        $this->assertSame(['target_1' => 70.0, 'target_2' => 85.0, 'source' => 'collector'], $performance->targetFor($this->nov, $this->budi->id, $team->id));
        $this->actingAs($this->admin)->put(route('collection.targets.update', $this->nov), ['scope' => 'collector', 'user_id' => $this->budi->id, 'target_1' => 90, 'target_2' => 80])
            ->assertSessionHasErrors('target_2');

        // Target perusahaan & konfigurasi umum tidak berubah.
        $this->assertSame($companyBefore, CollectionTarget::all()->toArray());
        $this->assertSame('95', (string) app(ConfigurationService::class)->get('collection_target_1', 95));

        // 70% dari 150.000 = 105.000.
        $this->receipt(110000);
        $this->actingAs($this->admin)->post(route('collection.receipts.approve', CollectionReceipt::sole()));
        $summary = $performance->collectorSummary($this->budi->id, $this->nov);
        $this->assertSame(73.33, $summary['percentage']);
        $this->assertTrue($summary['target']['target_1']['achieved']);
        $this->assertFalse($summary['target']['target_2']['achieved']);
        $this->assertTrue(AuditLog::where('module', 'collection')->where('auditable_type', CollectorTarget::class)->exists());

        $this->actingAs($this->admin)->get(route('collection.reports.index', ['periode' => $this->nov->id, 'petugas' => $this->budi->id]))
            ->assertOk()->assertSee('Budi')->assertSee('Tim Utara')->assertSee('Kalikatir');
    }

    public function test_admin_pages_render(): void
    {
        $this->receipt(10000);
        foreach ([
            route('collection.assignments.index'), route('collection.assignments.show', $this->task), route('collection.villages.index'),
            route('collection.collectors.index'), route('collection.receipts.index'), route('collection.reports.index'),
        ] as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk();
        }
        foreach ([route('collection.my.index'), route('collection.my.show', $this->task), route('collection.my.history')] as $url) {
            $this->actingAs($this->budi)->get($url)->assertOk();
        }
    }

    public function test_api_tasks_are_scoped_and_approval_works(): void
    {
        $sari = $this->collector('Sari');
        config(['services.gudang.url' => 'http://gudang.test']);
        $users = ['token-budi' => $this->budi, 'token-sari' => $sari, 'token-admin' => $this->admin];
        Http::fake(['http://gudang.test/api/auth/me' => function ($request) use ($users) {
            $user = $users[str_replace('Bearer ', '', $request->header('Authorization')[0] ?? '')] ?? null;

            return Http::response(['data' => ['id' => $user->master_user_id, 'status' => 'aktif', 'role' => $user->role]]);
        }]);

        $this->withToken('token-budi')->getJson('/api/v1/collection/my/tasks')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.outstanding', 150000);
        $this->withToken('token-sari')->getJson('/api/v1/collection/my/tasks')->assertOk()->assertJsonCount(0, 'data');
        $this->withToken('token-sari')->getJson('/api/v1/collection/my/tasks/'.$this->task->id)->assertForbidden();
        $this->withToken('token-budi')->getJson('/api/v1/collection/assignments?billing_period_id='.$this->nov->id)->assertForbidden();

        $this->withToken('token-budi')->postJson('/api/v1/collection/my/tasks/'.$this->task->id.'/receipts', [
            'billing_id' => $this->billing->id, 'amount' => 150000, 'received_at' => today()->toDateString(), 'payment_method' => 'cash',
        ])->assertCreated()->assertJsonPath('data.status', 'pending');

        $id = CollectionReceipt::sole()->id;
        $this->withToken('token-admin')->postJson("/api/v1/collection/receipts/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertSame(Billing::STATUS_PAID, $this->billing->fresh()->status);
        $this->withToken('token-admin')->getJson('/api/v1/collection/report?billing_period_id='.$this->nov->id)->assertOk()
            ->assertJsonPath('data.overall.collected', 150000);
    }
}
