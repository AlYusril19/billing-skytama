<?php

namespace Tests\Feature\Finance;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\CustomerCompensation;
use App\Models\CustomerDeposit;
use App\Models\CustomerService;
use App\Models\NotificationLog;
use App\Models\OpeningBalanceBatch;
use App\Models\Payment;
use App\Models\ServicePackage;
use App\Models\User;
use App\Services\Billing\BillingAdjustmentService;
use App\Services\Billing\BillingService;
use App\Services\Billing\OpeningBalanceService;
use App\Services\Collection\AssignmentService;
use App\Services\Compensation\CompensationService;
use App\Services\CustomerService\PackageChangeService;
use App\Services\Deposit\DepositService;
use App\Services\Payment\PaymentService;
use App\Support\Permissions;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\Permission\Models\Role;

/**
 * Migrasi saldo awal (cut-over): tunggakan lama, bayar sebagian, bayar di muka.
 * Rancangan: docs/modules/OPENING-BALANCE.md.
 */
class OpeningBalanceTest extends FinanceTestCase
{
    private const HEADER = ['Kode Customer', 'Jenis', 'Bulan', 'Nominal Tagihan', 'Sudah Dibayar', 'Jatuh Tempo', 'Nominal Saldo', 'Catatan'];

    /** @param  list<list<mixed>>  $rows */
    private function xlsx(array $rows, array $header = self::HEADER): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'obt').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues($header));
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return new UploadedFile($path, 'saldo-awal.xlsx', null, null, true);
    }

    private function service(): OpeningBalanceService
    {
        return app(OpeningBalanceService::class);
    }

    /** Pratinjau + posting; mengembalikan batch. */
    private function import(array $rows, float $control, float $deposit = 0, string $cutover = '2026-12-01'): OpeningBalanceBatch
    {
        $preview = $this->service()->preview($this->xlsx($rows), [
            'cutover_date' => $cutover, 'control_receivable' => $control, 'control_deposit' => $deposit,
        ], $this->user);
        $this->assertTrue($preview['valid'], json_encode($preview['blockers'] + ['errors' => $preview['errors']]));

        return $this->service()->post($preview['token'], $this->user);
    }

    public function test_imports_non_consecutive_arrears_and_partial_payment_without_payments_or_notifications(): void
    {
        $this->travelTo('2026-11-28');
        $service = $this->activeService('2026-01-01');
        $code = $service->customer->customer_code;

        $batch = $this->import([
            [$code, 'tagihan', '2026-07', 150000, null, '2026-07-05', null, 'kartu 45'],
            [$code, 'tagihan', '09/2026', 'Rp 150.000', '50.000', null, null, null],
        ], 250000);

        $this->assertSame(2, $batch->billing_count);
        $this->assertEquals(250000, $batch->billing_amount);
        $this->assertStringStartsWith('OB20261201-', $batch->code);

        $billings = Billing::orderBy('period_start')->get();
        $this->assertCount(2, $billings, 'Agustus tidak ada (sudah lunas)');
        [$july, $september] = $billings;

        $this->assertSame(Billing::TYPE_OPENING, $july->billing_type);
        $this->assertStringStartsWith('MIG2607', $july->invoice_number);
        $this->assertEquals(150000, $july->total_amount);
        $this->assertSame('2026-07-05', $july->due_date->toDateString());
        $this->assertTrue($july->isOverdue(), 'jatuh tempo asli → umur piutang akurat');

        $this->assertEquals(100000, $september->total_amount, 'nominal = sisa');
        $this->assertSame(['original_amount' => 150000.0, 'paid_before_cutover' => 50000.0], array_intersect_key($september->openingInfo(), array_flip(['original_amount', 'paid_before_cutover'])));
        $this->assertSame('2026-09-05', $september->due_date->toDateString(), 'kosong = tanggal tagih bulan itu');

        $this->assertSame(['closed', 'closed'], BillingPeriod::whereIn('code', ['BP202607', 'BP202609'])->pluck('status')->all());
        $this->assertFalse(BillingPeriod::where('code', 'BP202608')->exists());
        $this->assertSame(0, Payment::count(), 'tidak ada pembayaran palsu');
        $this->assertSame(0, NotificationLog::count(), 'tidak ada WA saat posting');
        $this->assertSame(1, AuditLog::where('event', 'opening_balance.posted')->count());

        $this->get(route('billings.show', $september))->assertOk()->assertSee('Dibayar sebelum migrasi')->assertSee('Saldo awal');
        $this->get(route('billings.invoice', $september))->assertOk()->assertSee('pembukuan lama');
        $this->get(route('billings.index', ['billing_type' => 'opening']))->assertOk()->assertSee($july->invoice_number);
    }

    public function test_advance_payment_becomes_non_cash_deposit_that_pays_the_first_generated_bill(): void
    {
        $this->travelTo('2026-11-28');
        $service = $this->activeService('2026-01-01');

        $batch = $this->import([[$service->customer->customer_code, 'saldo', null, null, null, null, 300000, 'bayar Des-Jan']], 0, 300000);

        $deposit = CustomerDeposit::sole();
        $this->assertSame('opening', $deposit->source);
        $this->assertFalse($deposit->is_cash);
        $this->assertSame('2026-11-30', $deposit->received_date->toDateString());
        $this->assertSame([$deposit->id], $batch->depositIds());
        $this->assertEquals(0, app(DepositService::class)->cashSummary('2026-11-01', '2026-11-30')['received'], 'bukan kas bulan ini');
        $this->assertFalse(AuditLog::where('event', 'deposit.recorded')->exists(), 'audit satu event per batch');

        $this->travelTo('2026-12-01');
        app(BillingService::class)->generate($this->period(2026, 12));

        $this->assertSame(Billing::STATUS_PAID, Billing::sole()->status);
        $this->assertEquals(150000, $deposit->fresh()->remainingAmount());
    }

    public function test_invalid_rows_are_all_reported_and_nothing_is_saved(): void
    {
        $this->travelTo('2026-11-28');
        $a = $this->activeService('2026-01-01');
        $b = $this->activeService('2026-01-01');
        $archived = $this->activeService('2026-01-01');
        $archived->customer->delete();

        $preview = $this->service()->preview($this->xlsx([
            [$a->customer->customer_code, 'tagihan', '2026-12', 150000, null, null, null, null],   // 2: bulan cut-over
            [$a->customer->customer_code, 'tagihan', '2026-10', 150000, 150000, null, null, null], // 3: lunas
            [$a->customer->customer_code, 'tagihan', '2026-09', 150000, null, null, null, null],   // 4: ok
            [$a->customer->customer_code, 'tagihan', '2026-09', 150000, null, null, null, null],   // 5: duplikat
            ['CUS999999', 'tagihan', '2026-09', 150000, null, null, null, null],                     // 6: tidak ada
            [$b->customer->customer_code, 'tagihan', '2026-10', 150000, null, null, null, null],   // 7: ok
            [$b->customer->customer_code, 'saldo', null, null, null, null, 20000, null],           // 8: campur
            [$archived->customer->customer_code, 'tagihan', '2026-10', 'abc', null, null, null, null], // 9
            [$a->customer->customer_code, 'cicilan', '2026-08', 150000, null, null, null, null],   // 10: jenis
        ]), ['cutover_date' => '2026-12-01', 'control_receivable' => 300000, 'control_deposit' => 0], $this->user);

        $this->assertFalse($preview['valid']);
        $this->assertSame([2, 3, 5, 6, 8, 9, 10], array_keys($preview['errors']));
        $this->assertStringContainsString('tidak sebelum bulan cut-over', $preview['errors'][2][0]);
        $this->assertStringContainsString('lunas tidak perlu diimpor', $preview['errors'][3][0]);
        $this->assertStringContainsString('baris 4', $preview['errors'][5][0]);
        $this->assertStringContainsString('tidak ditemukan', $preview['errors'][6][0]);
        $this->assertStringContainsString('juga punya tunggakan', implode(' ', $preview['errors'][8]));
        $this->assertStringContainsString('diarsipkan', implode(' ', $preview['errors'][9]));

        $this->expectException(DomainException::class);
        try {
            $this->service()->post($preview['token'], $this->user);
        } finally {
            $this->assertSame(0, Billing::count());
            $this->assertSame(0, OpeningBalanceBatch::count());
            $this->assertFalse(BillingPeriod::where('code', 'BP202609')->exists());
        }
    }

    public function test_control_total_must_match_and_same_file_cannot_be_posted_twice(): void
    {
        $this->travelTo('2026-11-28');
        $service = $this->activeService('2026-01-01');
        $rows = [[$service->customer->customer_code, 'tagihan', '2026-10', 150000, 25000, null, null, null]];

        $wrong = $this->service()->preview($this->xlsx($rows), ['cutover_date' => '2026-12-01', 'control_receivable' => 150000], $this->user);
        $this->assertFalse($wrong['valid']);
        $this->assertStringContainsString('tidak sama dengan total kontrol piutang', $wrong['blockers'][0]);

        $file = $this->xlsx($rows);
        $first = $this->service()->preview($file, ['cutover_date' => '2026-12-01', 'control_receivable' => 125000], $this->user);
        $this->service()->post($first['token'], $this->user);

        $again = $this->service()->preview($file, ['cutover_date' => '2026-12-01', 'control_receivable' => 125000], $this->user);
        $this->assertFalse($again['valid']);
        $this->assertStringContainsString('sudah punya tagihan', implode(' ', $again['errors'][2]));
        $this->assertStringContainsString('sudah diposting', implode(' ', $again['blockers']));
    }

    public function test_suspend_restore_compensation_and_upgrade_never_change_opening_bills(): void
    {
        $this->enableProrate();
        $this->travelTo('2026-11-28');
        $service = $this->activeService('2026-01-01');
        $this->import([[$service->customer->customer_code, 'tagihan', '2026-11', 150000, 40000, null, null, null]], 110000);
        $opening = Billing::sole();

        // Suspend & restore di siklus yang sama (tanpa penjaga, tagihan ini akan dipotong prorata).
        $service->update(['status' => CustomerService::STATUS_SUSPENDED]);
        $this->travelTo('2026-11-29');
        $service->fresh()->update(['status' => CustomerService::STATUS_ACTIVE]);
        $this->assertEquals(110000, $opening->fresh()->total_amount);
        $this->assertSame(Billing::STATUS_UNPAID, $opening->fresh()->status);

        // Kompensasi gangguan November tidak memotong saldo awal.
        [$compensation] = app(CompensationService::class)->create($service->fresh(), [
            'method' => 'downtime', 'downtime_start' => '2026-11-10 08:00', 'downtime_end' => '2026-11-11 08:00', 'reason' => 'Gangguan FO',
        ]);
        app(CompensationService::class)->approve($compensation);
        $this->assertEquals(110000, $opening->fresh()->total_amount);
        $this->assertEquals(0, $opening->fresh()->discount);
        $this->assertSame(CustomerCompensation::STATUS_APPROVED, $compensation->fresh()->status, 'menunggu tagihan berikutnya');

        // Upgrade paket tidak ditolak oleh periode migrasi yang ditutup & tidak mengubah saldo awal.
        $package = ServicePackage::create([
            'service_catalog_id' => $service->package->service_catalog_id, 'package_code' => 'PKG-UP',
            'name' => 'Paket 50 Mbps', 'monthly_price' => 250000, 'is_active' => true,
        ]);
        app(PackageChangeService::class)->change($service->fresh(), ['service_package_id' => $package->id]);
        $this->assertEquals(110000, $opening->fresh()->total_amount);

        $this->expectException(DomainException::class);
        app(BillingAdjustmentService::class)->recalculateNow($opening->fresh(), 'uji');
    }

    public function test_generate_after_import_bills_cutover_month_normally_and_arrears_reach_collection_and_payment(): void
    {
        $this->travelTo('2026-11-28');
        $service = $this->activeService('2026-01-01');
        $this->import([
            [$service->customer->customer_code, 'tagihan', '2026-07', 150000, null, null, null, null],
            [$service->customer->customer_code, 'tagihan', '2026-09', 150000, 50000, null, null, null],
        ], 250000);

        $this->travelTo('2026-12-01');
        $december = $this->period(2026, 12);
        $this->assertSame(1, app(BillingService::class)->generate($december));
        $regular = Billing::where('billing_period_id', $december->id)->sole();
        $this->assertSame(Billing::TYPE_REGULAR, $regular->billing_type);
        $this->assertStringStartsWith('INV2612', $regular->invoice_number);

        // Penagihan kolektif mengambil tunggakan lama + tagihan berjalan.
        $scoped = app(AssignmentService::class)->scopedBillings($service->customer_id, $december);
        $this->assertSame(3, $scoped->count());
        $this->assertEquals(400000, $scoped->sum(fn (Billing $b) => $b->outstandingAmount()));

        // Pembayaran biasa melunasi tagihan saldo awal; kelebihan → tunggakan berikutnya.
        $july = Billing::where('invoice_number', 'like', 'MIG2607%')->sole();
        $result = app(PaymentService::class)->recordWithExcess($july, [
            'amount' => 250000, 'payment_date' => '2026-12-02', 'payment_method' => 'cash',
        ]);
        $this->assertSame(Billing::STATUS_PAID, $july->fresh()->status);
        $this->assertSame(Billing::STATUS_PAID, Billing::where('invoice_number', 'like', 'MIG2609%')->sole()->status);
        $this->assertCount(1, $result['others']);
    }

    public function test_batch_can_be_reverted_only_before_any_transaction_and_file_can_be_reimported(): void
    {
        $this->travelTo('2026-11-28');
        $service = $this->activeService('2026-01-01');
        $rows = [[$service->customer->customer_code, 'tagihan', '2026-10', 150000, null, null, null, null]];
        $batch = $this->import($rows, 150000);
        $billing = Billing::sole();

        // Sudah ada pembayaran → tidak bisa dibatalkan.
        $payment = app(PaymentService::class)->record($billing, ['amount' => 10000, 'payment_date' => '2026-11-28', 'payment_method' => 'cash']);
        $this->assertNotEmpty($this->service()->revertBlockers($batch));
        $this->post(route('opening-balances.revert', $batch), ['reason' => 'salah file'])->assertSessionHas('error');
        $this->assertSame(1, Billing::count());

        $payment->delete();
        $this->assertSame([], $this->service()->revertBlockers($batch->fresh()));
        $this->post(route('opening-balances.revert', $batch), ['reason' => 'salah nominal'])->assertSessionHas('success');

        $this->assertSame(OpeningBalanceBatch::STATUS_REVERTED, $batch->fresh()->status);
        $this->assertSame(0, Billing::withTrashed()->count());
        $this->assertFalse(BillingPeriod::withTrashed()->where('code', 'BP202610')->exists(), 'periode migrasi yang kosong dihapus');
        $this->assertTrue(AuditLog::where('event', 'opening_balance.reverted')->exists());

        // File yang sama boleh diimpor lagi setelah batch dibatalkan.
        $this->import($rows, 150000);
        $this->assertSame(1, Billing::count());
    }

    public function test_existing_open_period_keeps_status_and_invoice_sequence_does_not_collide(): void
    {
        $this->travelTo('2026-11-10');
        $other = $this->activeService('2026-01-01');
        $november = $this->period(2026, 11);
        app(BillingService::class)->generate($november); // INV261100001

        $late = $this->activeService('2026-01-01');
        $this->import([[$late->customer->customer_code, 'tagihan', '2026-11', 150000, null, null, null, null]], 150000);

        $this->assertSame('generated', $november->fresh()->status, 'periode yang sudah ada tidak diubah');
        $this->assertSame('MIG261100002', Billing::where('customer_service_id', $late->id)->value('invoice_number'));

        // Tagihan susulan di periode yang sama tetap mendapat nomor unik.
        $third = $this->activeService('2026-01-01');
        app(BillingService::class)->billService($november, $third);
        $this->assertSame('INV261100003', Billing::where('customer_service_id', $third->id)->value('invoice_number'));
        $this->assertSame(3, Billing::where('billing_period_id', $november->id)->count());
        $this->assertNotNull($other);
    }

    public function test_web_flow_and_permission(): void
    {
        $this->travelTo('2026-11-28');
        $service = $this->activeService('2026-01-01');

        $this->get(route('opening-balances.index'))->assertOk()->assertSee('Saldo Awal');
        $this->get(route('opening-balances.template'))->assertOk();

        $response = $this->post(route('opening-balances.preview'), [
            'cutover_date' => '2026-12-01', 'control_receivable' => 150000, 'control_deposit' => 0,
            'file' => $this->xlsx([[$service->customer->customer_code, 'tagihan', '2026-10', 150000, null, null, null, null]]),
        ]);
        $response->assertRedirect();
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->get(route('opening-balances.index', ['token' => $query['token']]))->assertOk()->assertSee('Posting Saldo Awal');

        $this->post(route('opening-balances.store'), ['token' => $query['token']])->assertRedirect();
        $batch = OpeningBalanceBatch::sole();
        $this->get(route('opening-balances.show', $batch))->assertOk()->assertSee($batch->code)->assertSee('Batalkan Batch');

        // Operator bawaan tidak punya hak migrasi saldo awal.
        $this->assertFalse(Role::findByName(Permissions::OPERATOR)->hasPermissionTo('billing.opening-balance'));
        $this->assertTrue(Role::findByName(Permissions::ADMIN)->hasPermissionTo('billing.opening-balance'));
        $operator = User::factory()->withBillingRole(Permissions::OPERATOR)->create();
        $this->actingAs($operator)->get(route('opening-balances.index'))->assertForbidden();
    }

    public function test_api_preview_post_show_and_api_key_is_rejected(): void
    {
        $this->travelTo('2026-11-28');
        $service = $this->activeService('2026-01-01');
        $admin = User::factory()->withBillingRole(Permissions::ADMIN)->create();
        config(['services.gudang.url' => 'http://gudang.test']);
        Http::fake(['http://gudang.test/api/auth/me' => Http::response(['data' => [
            'id' => $admin->master_user_id, 'status' => 'aktif', 'role' => $admin->role,
        ]])]);
        $headers = ['Authorization' => 'Bearer token-'.$admin->id, 'Accept' => 'application/json'];

        $preview = $this->withHeaders($headers)->post(route('api.v1.opening-balances.preview'), [
            'cutover_date' => '2026-12-01', 'control_receivable' => 100000,
            'file' => $this->xlsx([[$service->customer->customer_code, 'tagihan', '2026-10', 150000, 50000, null, null, null]]),
        ])->assertOk()
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.summary.billing_amount', '100000.00')
            ->json('data');

        $batch = $this->withHeaders($headers)->postJson(route('api.v1.opening-balances.store'), ['token' => $preview['token']])
            ->assertCreated()->json('data');

        $this->withHeaders($headers)->getJson(route('api.v1.opening-balances.show', $batch['id']))
            ->assertOk()
            ->assertJsonPath('data.billings.0.opening.paid_before_cutover', 50000)
            ->assertJsonPath('data.revert_blockers', []);

        $this->withHeaders($headers)->getJson(route('api.v1.billings.index', ['billing_type' => 'opening']))
            ->assertOk()->assertJsonPath('data.0.billing_type', 'opening');

        // API key tidak punya pelaku: ditolak walau permission-nya diberikan.
        $this->flushHeaders();
        config(['services.billing_api.key' => 'kunci-uji', 'services.billing_api.permissions' => 'billing.opening-balance']);
        $this->withHeaders(['X-API-Key' => 'kunci-uji', 'Accept' => 'application/json'])
            ->postJson(route('api.v1.opening-balances.revert', $batch['id']), ['reason' => 'uji api key'])
            ->assertForbidden();
        $this->assertSame(OpeningBalanceBatch::STATUS_POSTED, OpeningBalanceBatch::sole()->status);
    }
}
