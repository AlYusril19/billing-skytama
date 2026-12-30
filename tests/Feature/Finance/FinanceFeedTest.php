<?php

namespace Tests\Feature\Finance;

use App\Models\Billing;
use App\Models\CashAccount;
use App\Models\CollectionAssignment;
use App\Models\CollectionReceipt;
use App\Models\CompanyBankAccount;
use App\Models\Customer;
use App\Models\CustomerDeposit;
use App\Models\DepositRefund;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Models\PaymentCancellation;
use App\Models\RevenueShare;
use App\Models\ServiceRefund;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Cashier\CashierService;
use App\Services\Collection\FieldService;
use App\Services\Deposit\DepositService;
use App\Services\Integration\ApiClientService;
use App\Services\Payment\PaymentCancellationService;
use App\Services\Payment\PaymentService;
use App\Services\PaymentGateway\GatewayFeeService;
use App\Services\PaymentGateway\OnlinePaymentService;
use App\Support\Permissions;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * API finance (docs/API-FINANCE-V1.md): setiap uang masuk / keluar tepat satu baris, yang dibatalkan tetap terkirim,
 * dan pencatatan kas, sumber, serta bukti di form web.
 */
class FinanceFeedTest extends FinanceTestCase
{
    private const KEY = ['X-API-Key' => 'k'];

    protected function setUp(): void
    {
        parent::setUp();
        // Tunai yang dicatat admin langsung masuk kas finance; yang dipegang operator / kasir diuji di CashHandoverTest.
        $this->user = User::factory()->withBillingRole(Permissions::SUPERADMIN)->withBillingRole(Permissions::ADMIN)->create();
        $this->actingAs($this->user);
        Storage::fake('local');
        config(['services.billing_api.key' => 'k', 'services.billing_api.permissions' => 'finance.read']);
        $this->travelTo('2026-11-20 10:00:00');
    }

    // ── Bantuan ──

    /** @return array{0: Customer, 1: list<Billing>} satu layanan dengan $count tagihan bulanan 150.000 (terakhir November) */
    private function customerWithBills(int $count = 1): array
    {
        $customer = $this->makeCustomer();
        $this->activeService('2026-01-01', customer: $customer);
        for ($month = 12 - $count; $month <= 11; $month++) {
            app(BillingService::class)->generate($this->period(2026, $month));
        }

        return [$customer, Billing::where('customer_id', $customer->id)->orderBy('due_date')->get()->all()];
    }

    private function pay(Billing $billing, float $amount, string $method = 'cash', array $data = []): array
    {
        return app(PaymentService::class)->recordWithExcess($billing->fresh(), $data + [
            'amount' => $amount, 'payment_date' => '2026-11-20', 'payment_method' => $method, 'excess_to_deposit' => true,
        ], $this->user->id);
    }

    private function bank(string $number = '111'): CompanyBankAccount
    {
        return CompanyBankAccount::create(['bank_code' => 'BCA', 'account_number' => $number, 'account_name' => 'PT Skytama', 'is_active' => true]);
    }

    private function online(array $attrs): OnlinePayment
    {
        static $n = 0;
        $n++;

        return OnlinePayment::create($attrs + [
            'gateway' => 'duitku', 'merchant_order_id' => 'ORD-'.$n, 'reference' => 'REF-'.$n, 'status' => 'pending', 'purpose' => 'billing', 'payment_code' => 'BC',
        ]);
    }

    private function settle(OnlinePayment $online, array $info = []): OnlinePayment
    {
        return app(OnlinePaymentService::class)->settle($online, $info);
    }

    private function share(array $attrs = []): RevenueShare
    {
        [$customer, [$billing]] = $this->customerWithBills();

        return RevenueShare::create($attrs + [
            'number' => 'RS-'.$billing->id, 'customer_id' => $customer->id, 'customer_service_id' => $billing->customer_service_id, 'billing_id' => $billing->id,
            'customer_name' => $customer->name, 'service_number' => $billing->service_number, 'invoice_number' => $billing->invoice_number,
            'billing_total' => 150000, 'amount' => 40000, 'status' => 'pending', 'payout_date' => '2026-11-20',
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $what = 'uang-masuk', array $query = []): array
    {
        return $this->getJson("/api/v1/finance/{$what}?".http_build_query($query), self::KEY)->assertOk()->json('data');
    }

    // ── Pembatalan ──

    public function test_cancelled_payment_keeps_its_id_and_arrives_through_changed_since(): void
    {
        $bank = $this->bank();
        [, [$billing]] = $this->customerWithBills();
        $payment = $this->pay($billing, 150000, 'transfer', ['sender_bank' => 'bri', 'sender_account_name' => 'Budi', 'reference_number' => 'TRF-9', 'destination_account_id' => $bank->id])['payment'];

        $row = $this->rows()[0];
        $this->assertSame("bayar-{$payment->id}", $row['id']);
        $this->assertSame('dikonfirmasi', $row['status']);
        $this->assertSame(150000, $row['jumlah']);
        $this->assertSame('bank-'.$bank->id, $row['rekening_tujuan']['id']);
        $this->assertSame('Budi', $row['pengirim']['nama']);
        $this->assertSame([], $row['perlu_dicek']);
        $this->assertNull($row['dibatalkan']);

        $this->travelTo('2026-11-25 09:00:00');
        $owner = User::factory()->withBillingRole(Permissions::SUPERADMIN)->create(['name' => 'Owner']);
        app(PaymentCancellationService::class)->request($payment->fresh(), 'Salah pelanggan', $owner);
        $this->assertSame(0, Payment::count());

        $rows = $this->rows('uang-masuk', ['diubah_sejak' => now('Asia/Jakarta')->subMinute()->toIso8601String()]);
        $this->assertCount(1, $rows);
        $this->assertSame("bayar-{$payment->id}", $rows[0]['id']);
        $this->assertSame('dibatalkan', $rows[0]['status']);
        $this->assertSame('2026-11-20', $rows[0]['tanggal_bayar']);
        $this->assertSame('Salah pelanggan', $rows[0]['dibatalkan']['alasan']);
        $this->assertSame('Owner', $rows[0]['dibatalkan']['oleh']);
        $this->assertSame('TRF-9', $rows[0]['nomor_referensi']);
        $this->assertSame('bank-'.$bank->id, $rows[0]['rekening_tujuan']['id']);
        $this->assertCount(1, $this->rows());

        $this->getJson("/api/v1/finance/uang-masuk/bayar-{$payment->id}", self::KEY)->assertOk()->assertJsonPath('data.status', 'dibatalkan');
        $this->getJson('/api/v1/finance/ringkasan?dari=2026-11-01&sampai=2026-11-30', self::KEY)->assertOk()
            ->assertJsonPath('data.uang_masuk.jumlah', 0)->assertJsonPath('data.uang_masuk.dibatalkan.jumlah', 150000);
    }

    public function test_pending_or_rejected_cancellation_changes_nothing(): void
    {
        [, [$billing]] = $this->customerWithBills();
        $payment = $this->pay($billing, 150000)['payment'];
        foreach (['pending', 'rejected'] as $status) {
            PaymentCancellation::create(['payment_id' => $payment->id, 'billing_id' => $billing->id, 'amount' => 150000, 'payment_date' => '2026-11-20',
                'payment_method' => 'cash', 'payment_snapshot' => $payment->getAttributes(), 'reason' => 'x', 'status' => $status, 'requested_by' => $this->user->id, 'decided_at' => now()]);
        }

        $rows = $this->rows();
        $this->assertCount(1, $rows);
        $this->assertSame('dikonfirmasi', $rows[0]['status']);
    }

    // ── Deposit ──

    public function test_deposit_is_counted_once_and_using_the_balance_is_not_income(): void
    {
        [$customer, [$billing]] = $this->customerWithBills();
        $deposits = app(DepositService::class);
        $deposit = $deposits->record($customer, ['amount' => 200000, 'received_date' => '2026-11-18', 'payment_method' => 'cash', 'source' => 'overpayment'], $this->user->id);
        $deposits->record($customer, ['amount' => 999000, 'received_date' => '2026-11-18', 'source' => 'opening', 'is_cash' => false], $this->user->id);
        $deposits->allocate($billing->fresh(), 150000.0, $this->user->id);
        $this->assertSame(1, Payment::where('payment_method', 'deposit')->count());

        // Kelebihan karena penyesuaian tagihan: baris payments minus + saldo nontunai.
        $deposits->transferExcessFromBilling($billing->fresh(), 50000, 'prorata', $this->user->id);

        $rows = $this->rows();
        $this->assertSame(["deposit-{$deposit->id}"], array_column($rows, 'id'));
        $this->assertSame(200000, $rows[0]['jumlah']);
        $this->assertSame('tunai', $rows[0]['metode']);
        $this->assertSame('Cash Finance', $rows[0]['rekening_tujuan']['nama']);
    }

    public function test_deposit_method_without_any_balance_behind_it_is_sent_with_a_flag(): void
    {
        [, [$billing]] = $this->customerWithBills();
        $this->pay($billing, 150000, 'deposit');

        $this->assertSame(['deposit_tanpa_saldo'], $this->rows()[0]['perlu_dicek']);
    }

    // ── Kelebihan bayar ──

    public function test_overpayment_rows_add_up_to_the_money_received_and_share_a_group(): void
    {
        $bank = $this->bank();
        [, [$first]] = $this->customerWithBills(2);
        $this->pay($first, 400000, 'transfer', ['sender_bank' => 'bca', 'destination_account_id' => $bank->id, 'proof_path' => 'payment-proofs/a.jpg']);

        $rows = $this->rows();
        $this->assertCount(3, $rows); // 2 tagihan + 1 saldo
        $this->assertSame(400000, array_sum(array_column($rows, 'jumlah')));
        $this->assertCount(1, array_unique(array_column($rows, 'kelompok')));
        $this->assertNotNull($rows[0]['kelompok']);
        foreach ($rows as $row) {
            $this->assertSame('bank-'.$bank->id, $row['rekening_tujuan']['id']);
            $this->assertTrue($row['ada_bukti']);
        }
    }

    public function test_cash_always_goes_to_the_finance_cash_account(): void
    {
        [, [$first]] = $this->customerWithBills(2);
        $vault = CashAccount::where('name', 'Kas Brankas')->sole();
        $this->pay($first, 350000, 'cash', ['cash_account_id' => $vault->id]); // pilihan kas dari klien lama diabaikan

        $this->assertSame(['kas-'.CashAccount::defaultId()], array_values(array_unique(array_column(array_column($this->rows(), 'rekening_tujuan'), 'id'))));
    }

    // ── Duitku ──

    public function test_one_online_transaction_is_one_row_even_when_it_settles_several_bills(): void
    {
        [$customer, [$first, $second]] = $this->customerWithBills(2);
        $online = $this->settle($this->online(['billing_id' => $first->id, 'customer_id' => $customer->id, 'amount' => 400000]));

        $rows = $this->rows();
        $this->assertSame(["duitku-{$online->id}"], array_column($rows, 'id'));
        $this->assertSame(400000, $rows[0]['jumlah']);
        $this->assertNull($rows[0]['biaya_admin']);
        $this->assertNull($rows[0]['jumlah_bersih']);
        $this->assertSame([], $rows[0]['perlu_dicek']);
        $this->assertSame([150000, 150000, 100000], array_column($rows[0]['rincian'], 'jumlah'));
        $this->assertSame([$first->invoice_number, $second->invoice_number], array_column(array_column($rows[0]['rincian'], 'tagihan'), 'nomor'));

        // Biaya diketahui belakangan → baris yang sama datang lagi.
        $this->travel(2)->hours();
        app(GatewayFeeService::class)->setManual($online, 4000, $this->user);
        $row = $this->rows('uang-masuk', ['diubah_sejak' => now('Asia/Jakarta')->subMinute()->toIso8601String()])[0];
        $this->assertSame([4000, 396000], [$row['biaya_admin'], $row['jumlah_bersih']]);
        $this->getJson('/api/v1/finance/ringkasan?dari=2026-11-01&sampai=2026-11-30', self::KEY)
            ->assertJsonPath('data.duitku.kotor', 400000)->assertJsonPath('data.duitku.bersih', 396000)->assertJsonPath('data.uang_masuk.jumlah', 400000);
    }

    public function test_online_topup_unrecorded_and_unlinked_duitku_payments(): void
    {
        [$customer, [$billing]] = $this->customerWithBills();
        $this->pay($billing, 150000, 'duitku'); // dicatat lewat API lama tanpa transaksi online
        $topup = $this->settle($this->online(['customer_id' => $customer->id, 'purpose' => 'deposit', 'amount' => 75000]));
        $lost = $this->online(['customer_id' => $customer->id, 'amount' => 20000, 'status' => 'paid', 'paid_at' => now()]);
        $this->online(['customer_id' => $customer->id, 'amount' => 33000]); // belum dibayar

        $rows = collect($this->rows())->keyBy('id');
        $this->assertCount(3, $rows);
        $this->assertSame(['duitku_tanpa_transaksi'], $rows['bayar-'.Payment::sole()->id]['perlu_dicek']);
        $this->assertSame([], $rows["duitku-{$topup->id}"]['perlu_dicek']);
        $this->assertSame('saldo', $rows["duitku-{$topup->id}"]['rincian'][0]['jenis']);
        $this->assertSame(['belum_tercatat'], $rows["duitku-{$lost->id}"]['perlu_dicek']);
    }

    public function test_sandbox_is_marked_and_never_sent_in_production_and_date_uses_jakarta_time(): void
    {
        [$customer] = $this->customerWithBills();
        $sandbox = $this->online(['customer_id' => $customer->id, 'amount' => 10000, 'status' => 'paid', 'is_sandbox' => true, 'paid_at' => now()]);
        $real = $this->online(['customer_id' => $customer->id, 'amount' => 20000, 'status' => 'paid', 'is_sandbox' => false,
            'paid_at' => Carbon::parse('2026-11-21 02:00', 'Asia/Jakarta')->setTimezone(config('app.timezone'))]);

        $this->assertTrue(collect($this->rows())->firstWhere('id', "duitku-{$sandbox->id}")['uji_coba']);
        $rows = $this->rows('uang-masuk', ['dari' => '2026-11-21', 'sampai' => '2026-11-21']);
        $this->assertSame(["duitku-{$real->id}"], array_column($rows, 'id'));
        $this->assertSame('2026-11-21', $rows[0]['tanggal_bayar']);

        $this->app['env'] = 'production';
        config(['services.finance_api.require_https' => false]);
        $this->assertSame(["duitku-{$real->id}"], array_column($this->rows(), 'id'));
        config(['services.finance_api.require_https' => true]);
        $this->getJson('http://localhost/api/v1/finance/uang-masuk', self::KEY)->assertForbidden();
        $this->getJson('https://localhost/api/v1/finance/uang-masuk', self::KEY)->assertOk();
    }

    // ── Kolektor & kasir ──

    public function test_collector_money_counts_only_after_approval_on_the_approval_date(): void
    {
        [, [$billing]] = $this->customerWithBills();
        $collector = $this->makeUser();
        $receipt = CollectionReceipt::create(['billing_id' => $billing->id, 'collector_user_id' => $collector->id, 'amount' => 150000, 'received_at' => '2026-11-15',
            'payment_method' => 'cash', 'proof_path' => 'collection/x.jpg', 'status' => 'pending'] + $this->receiptOwner($billing, $collector));

        $this->assertSame([], $this->rows());
        $this->getJson('/api/v1/finance/ringkasan?dari=2026-11-01&sampai=2026-11-30', self::KEY)->assertJsonPath('data.menunggu_pengesahan_kolektor.jumlah', 150000);

        app(FieldService::class)->approve($receipt, $this->user);

        $rows = $this->rows();
        $this->assertCount(1, $rows);
        $this->assertSame('2026-11-20', $rows[0]['tanggal_bayar']);
        $this->assertSame('kas-'.CashAccount::defaultId(), $rows[0]['rekening_tujuan']['id']);
        $this->assertTrue($rows[0]['ada_bukti']);
        $this->assertSame('2026-11-15', Payment::sole()->payment_date->toDateString(), 'tanggal di laporan lama tidak berubah');
        $this->getJson('/api/v1/finance/ringkasan?dari=2026-11-20&sampai=2026-11-20', self::KEY)
            ->assertJsonPath('data.uang_masuk.jumlah', 150000)->assertJsonPath('data.menunggu_pengesahan_kolektor.jumlah', 0);
    }

    /** Kolom wajib setoran: penugasan petugas. */
    private function receiptOwner(Billing $billing, User $collector): array
    {
        $assignment = CollectionAssignment::query()->forceCreate([
            'billing_period_id' => $billing->billing_period_id, 'customer_id' => $billing->customer_id, 'collector_user_id' => $collector->id, 'source' => 'manual', 'assigned_at' => now(),
        ]);

        return ['assignment_id' => $assignment->id];
    }

    public function test_cashier_change_is_not_income_and_rows_share_the_receipt(): void
    {
        [$customer, $bills] = $this->customerWithBills(2);
        app(CashierService::class)->pay($customer, array_map(fn ($b) => $b->id, $bills), 350000, false, $this->user);

        $rows = $this->rows();
        $this->assertSame(300000, array_sum(array_column($rows, 'jumlah')));
        $this->assertCount(1, array_unique(array_column($rows, 'kelompok')));
        $this->assertStringStartsWith('kasir-', $rows[0]['kelompok']);
        $this->assertSame('Cash Finance', $rows[0]['rekening_tujuan']['nama']);
    }

    // ── Uang keluar ──

    /**
     * Server UTC berganti hari pukul 07.00 WIB; tanggal ke finance tetap tanggal WIB, termasuk pada tanggal 1.
     *
     * @return array<string, array{0: string, 1: string}> waktu WIB, tanggal di finance
     */
    public static function officeHours(): array
    {
        return [
            'sebelum tengah malam' => ['2026-11-30 23:59', '2026-11-30'],
            '00.30 tanggal 1' => ['2026-12-01 00:30', '2026-12-01'],
            '06.59 tanggal 1' => ['2026-12-01 06:59', '2026-12-01'],
            '07.01 tanggal 1' => ['2026-12-01 07:01', '2026-12-01'],
        ];
    }

    #[DataProvider('officeHours')]
    public function test_cashier_money_uses_the_jakarta_date(string $jakarta, string $expected): void
    {
        [$customer, [$billing]] = $this->customerWithBills();
        $this->travelTo(Carbon::parse($jakarta, 'Asia/Jakarta')->setTimezone(config('app.timezone')));
        $cashier = app(CashierService::class);
        $receipt = $cashier->pay($customer, [$billing->id], 200000, true, $this->user);

        $payment = Payment::sole();
        $rows = collect($this->rows('uang-masuk', ['dari' => $expected, 'sampai' => $expected]));
        $this->assertSame(['bayar-'.$payment->id => $expected, 'deposit-'.$receipt->customer_deposit_id => $expected], $rows->pluck('tanggal_bayar', 'id')->sortKeys()->all());
        $this->assertSame(200000, $this->getJson("/api/v1/finance/ringkasan?dari={$expected}&sampai={$expected}", self::KEY)->assertOk()->json('data.uang_masuk.jumlah'));

        // Laporan kas dan tanggal bayar di billing tetap mengikuti hari server.
        $this->assertSame(today()->toDateString(), $payment->payment_date->toDateString());
        $this->assertSame(1, $cashier->report(today())['summary']['count']);

        // Setelah dibatalkan, tanggalnya tidak berubah.
        $owner = User::factory()->withBillingRole(Permissions::SUPERADMIN)->create();
        app(PaymentCancellationService::class)->request($receipt->fresh(), 'Salah pelanggan', $owner);
        $rows = collect($this->rows('uang-masuk', ['dari' => $expected, 'sampai' => $expected]));
        $this->assertSame(['dibatalkan'], $rows->pluck('status')->unique()->values()->all());
        $this->assertCount(2, $rows);
    }

    public function test_service_refund_from_several_deposits_is_one_row(): void
    {
        $bank = $this->bank();
        $service = $this->activeService('2026-06-01');
        foreach ([40000, 60000] as $amount) {
            app(DepositService::class)->record($service->customer, ['amount' => $amount, 'received_date' => '2026-11-10', 'payment_method' => 'cash', 'customer_service_id' => $service->id], $this->user->id);
        }
        $refund = ServiceRefund::create(['refund_number' => 'RF-1', 'customer_id' => $service->customer_id, 'customer_service_id' => $service->id, 'amount' => 100000, 'reason' => 'Berhenti', 'status' => 'pending']);

        $this->post(route('refunds.pay', $refund), ['paid_date' => '2026-11-20', 'payment_method' => 'transfer'])->assertSessionHasErrors(['source', 'proof']);
        $this->post(route('refunds.pay', $refund), ['paid_date' => '2026-11-20', 'payment_method' => 'transfer', 'source' => 'bank-'.$bank->id, 'proof' => UploadedFile::fake()->create('b.pdf', 20, 'application/pdf'),
            'recipient_bank' => 'BRI', 'recipient_account_number' => '777', 'recipient_account_name' => 'Budi'])->assertSessionHasNoErrors();

        $this->assertSame(2, DepositRefund::where('service_refund_id', $refund->id)->count());
        $rows = $this->rows('uang-keluar');
        $this->assertSame(["refund-layanan-{$refund->id}"], array_column($rows, 'id'));
        $this->assertSame(100000, $rows[0]['jumlah']);
        $this->assertSame('bank-'.$bank->id, $rows[0]['rekening_sumber']['id']);
        $this->assertSame('777', $rows[0]['penerima']['rekening']);
        $this->assertTrue($bank->fresh()->isUsed());

        // Bukti lewat URL bertanda tangan: tanpa API key, kedaluwarsa 10 menit, tidak bisa ditukar id-nya.
        $url = $this->getJson("/api/v1/finance/uang-keluar/refund-layanan-{$refund->id}", self::KEY)->assertOk()->json('data.url_bukti');
        $this->get($url)->assertOk();
        $this->get(str_replace("refund-layanan-{$refund->id}", 'refund-1', $url))->assertForbidden();
        $this->travel(11)->minutes();
        $this->get($url)->assertForbidden();
    }

    public function test_deposit_refund_form_requires_matching_source_while_old_api_still_works(): void
    {
        $bank = $this->bank();
        $customer = $this->makeCustomer();
        $deposit = app(DepositService::class)->record($customer, ['amount' => 100000, 'received_date' => '2026-11-10', 'payment_method' => 'cash'], $this->user->id);
        $form = ['amount' => 10000, 'refund_date' => '2026-11-20', 'reason' => 'Batal pasang'];
        $cash = CashAccount::defaultId();

        $this->post(route('deposits.refund', $deposit), $form + ['payment_method' => 'cash'])->assertSessionHasErrors('source');
        $this->post(route('deposits.refund', $deposit), $form + ['payment_method' => 'cash', 'source' => 'bank-'.$bank->id])->assertSessionHasErrors('source');
        $this->post(route('deposits.refund', $deposit), $form + ['payment_method' => 'transfer', 'source' => 'kas-'.$cash])->assertSessionHasErrors(['source', 'proof']);
        $this->post(route('deposits.refund', $deposit), $form + ['payment_method' => 'cash', 'source' => 'kas-999'])->assertSessionHasErrors('source');
        $this->assertSame(0, DepositRefund::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->post(route('deposits.refund', $deposit), $form + ['payment_method' => 'cash', 'source' => 'kas-'.$cash])->assertSessionHasNoErrors();

        // Klien API lama tidak mengirim sumber: tetap diterima, ditandai.
        config(['services.billing_api.permissions' => 'finance.read,deposits.view,deposits.refund']);
        $this->postJson(route('api.v1.deposits.refund', $deposit), $form + ['payment_method' => 'transfer'], self::KEY)->assertOk();

        $rows = $this->rows('uang-keluar');
        $this->assertSame([[], ['sumber_kosong']], array_column($rows, 'perlu_dicek'));
        $this->assertSame('kas-'.$cash, $rows[0]['rekening_sumber']['id']);
    }

    public function test_revenue_share_paid_out_is_sent_but_turned_into_balance_is_not(): void
    {
        $paid = $this->share();
        $this->post(route('revenue-shares.pay', $paid), ['payout_method' => 'cash', 'source' => 'kas-'.CashAccount::defaultId()])->assertSessionHasNoErrors();
        $saved = $this->share();
        $this->post(route('revenue-shares.pay', $saved), ['payout_method' => 'deposit'])->assertSessionHasNoErrors();

        $rows = $this->rows('uang-keluar');
        $this->assertSame(["revenue-share-{$paid->id}"], array_column($rows, 'id'));
        $this->assertSame(40000, $rows[0]['jumlah']);
        $this->assertSame([], $rows[0]['perlu_dicek']);

        $deposit = CustomerDeposit::where('source', 'revenue_share')->sole();
        $this->assertFalse($deposit->is_cash);
        $this->assertSame($saved->customer_id, $deposit->customer_id);
        $this->assertEquals(40000, $deposit->amount);
        $this->assertSame([], $this->rows());
        $this->post(route('revenue-shares.pay', $saved), ['payout_method' => 'deposit']);
        $this->assertSame(1, CustomerDeposit::where('source', 'revenue_share')->count());
    }

    // ── Pencatatan di form ──

    public function test_payment_form_and_edit_store_proof_and_ignore_a_chosen_cash_account(): void
    {
        [, [$billing]] = $this->customerWithBills();
        $vault = CashAccount::where('name', 'Kas Brankas')->sole();
        $this->post(route('billings.payments.store', $billing), ['amount' => 150000, 'payment_date' => '2026-11-20', 'payment_method' => 'cash', 'cash_account_id' => $vault->id,
            'proof' => UploadedFile::fake()->create('nota.pdf', 10, 'application/pdf')])->assertSessionHasNoErrors();

        $payment = Payment::sole();
        $this->assertSame(CashAccount::defaultId(), $payment->cash_account_id);
        Storage::disk('local')->assertExists($payment->proof_path);

        // Ubah info tanpa memilih kas / bukti: keduanya tetap.
        $this->put(route('payments.update', $payment), ['payment_method' => 'cash', 'notes' => 'dicek'])->assertSessionHasNoErrors();
        $this->assertSame([CashAccount::defaultId(), $payment->proof_path], [$payment->fresh()->cash_account_id, $payment->fresh()->proof_path]);

        // Gagal disimpan (tagihan sudah lunas): berkas ikut dibersihkan.
        $this->post(route('billings.payments.store', $billing), ['amount' => 1000, 'payment_date' => '2026-11-20', 'payment_method' => 'cash', 'proof' => UploadedFile::fake()->create('n2.pdf', 10, 'application/pdf')]);
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_forms_offer_cash_source_and_proof_and_proof_needs_permission(): void
    {
        $bank = $this->bank();
        [$customer, [$billing]] = $this->customerWithBills();
        $this->get(route('billings.payments.create', $billing))->assertOk()->assertDontSee('cash_account_id')->assertSee('name="proof"', false);
        $this->post(route('billings.payments.store', $billing), ['amount' => 150000, 'payment_date' => '2026-11-20', 'payment_method' => 'cash',
            'proof' => UploadedFile::fake()->create('nota.pdf', 10, 'application/pdf')])->assertSessionHasNoErrors();
        $payment = Payment::sole();
        // Bukti dibuka di popup, bukan tab baru; PDF dan gambar dibedakan dari nama berkas.
        $popup = 'href="'.route('money-proof', "bayar-{$payment->id}").'" data-proof-viewer data-proof-type="pdf"';
        $this->get(route('payments.edit', $payment))->assertOk()->assertSee('Lihat bukti saat ini')->assertSee($popup, false);
        $html = $this->get(route('billings.show', $billing))->assertOk()->assertSee('ke Cash Finance')->assertSee('Lihat bukti')->assertSee($popup, false)->getContent();
        $this->assertSame(1, substr_count($html, 'id="proofViewerModal"'));
        Storage::disk('local')->put('bukti/nota.JPG', 'x');
        $payment->forceFill(['proof_path' => 'bukti/nota.JPG'])->saveQuietly();
        $this->get(route('billings.show', $billing))->assertSee('data-proof-type="image"', false);
        $this->get(route('deposits.create', ['customer_id' => $customer->id]))->assertOk()->assertDontSee('cash_account_id');
        $deposit = app(DepositService::class)->record($customer, ['amount' => 50000, 'received_date' => '2026-11-20', 'payment_method' => 'cash'], $this->user->id);
        $this->get(route('deposits.show', $deposit))->assertOk()->assertSee('Diambil dari')->assertSee('bank-'.$bank->id);
        ServiceRefund::create(['refund_number' => 'RF-9', 'customer_id' => $customer->id, 'amount' => 50000, 'reason' => 'x', 'status' => 'pending']);
        $this->get(route('refunds.index'))->assertOk()->assertSee('Diambil dari');
        $this->get(route('revenue-shares.show', $this->share()))->assertOk()->assertSee('Diambil dari');

        $this->get(route('money-proof', "bayar-{$payment->id}"))->assertOk();
        $this->get(route('money-proof', 'bayar-9999'))->assertNotFound();
        $this->actingAs(User::factory()->withBillingRole(Permissions::CASHIER)->create())->get(route('money-proof', "bayar-{$payment->id}"))->assertForbidden();
    }

    // ── Kursor, filter, akses ──

    public function test_cursor_walks_every_row_once_across_sources_with_equal_timestamps(): void
    {
        [$customer, $bills] = $this->customerWithBills(4);
        $this->pay($bills[0], 50000);
        $this->pay($bills[1], 60000);
        $this->pay($bills[2], 70000);
        app(DepositService::class)->record($customer, ['amount' => 80000, 'received_date' => '2026-11-20', 'payment_method' => 'cash', 'source' => 'overpayment'], $this->user->id);
        $this->online(['customer_id' => $customer->id, 'amount' => 90000, 'status' => 'paid', 'paid_at' => now()]);
        $owner = User::factory()->withBillingRole(Permissions::SUPERADMIN)->create();
        app(PaymentCancellationService::class)->request(Payment::first(), 'Salah input', $owner);

        $all = $this->rows();
        $this->assertCount(5, $all);
        foreach ([1, 2, 3] as $size) {
            $seen = [];
            $cursor = null;
            do {
                $page = $this->getJson('/api/v1/finance/uang-masuk?'.http_build_query(['per_halaman' => $size, 'kursor' => $cursor]), self::KEY)->assertOk();
                $seen = [...$seen, ...array_column($page->json('data'), 'id')];
                $cursor = $page->json('kursor_berikut');
            } while ($cursor !== null);
            $this->assertSame(array_column($all, 'id'), $seen, "per_halaman={$size}");
        }

        $valid = array_sum(array_column(array_filter($all, fn ($r) => $r['status'] === 'dikonfirmasi'), 'jumlah'));
        $summary = $this->getJson('/api/v1/finance/ringkasan?dari=2026-11-01&sampai=2026-11-30', self::KEY)->assertOk();
        $summary->assertJsonPath('data.uang_masuk.jumlah', $valid);
        $this->assertSame($valid, array_sum(array_column($summary->json('data.uang_masuk.per_rekening'), 'jumlah')));

        $this->artisan('finance:cek', ['--dari' => '2026-11-01', '--sampai' => '2026-11-30'])->expectsOutputToContain('belum_tercatat')->assertSuccessful();
    }

    public function test_filters_and_invalid_parameters(): void
    {
        [, $bills] = $this->customerWithBills(2);
        $this->pay($bills[0], 50000, 'cash', ['payment_date' => '2026-11-02']);
        $this->pay($bills[1], 60000, 'cash', ['payment_date' => '2026-11-20']);

        $this->assertSame([60000], array_column($this->rows('uang-masuk', ['dari' => '2026-11-20', 'sampai' => '2026-11-20']), 'jumlah'));
        $this->assertSame([50000], array_column($this->rows('uang-masuk', ['sampai' => '2026-11-19']), 'jumlah'));
        // "+07:00" tanpa encode sampai sebagai spasi.
        $this->assertCount(2, $this->getJson('/api/v1/finance/uang-masuk?diubah_sejak=2026-11-20T00:00:00+07:00', self::KEY)->assertOk()->json('data'));
        foreach (['kursor=abc', 'diubah_sejak=besok', 'per_halaman=501', 'dari=20-11-2026', 'dari=2026-11-20&sampai=2026-11-01'] as $query) {
            $this->getJson("/api/v1/finance/uang-masuk?{$query}", self::KEY)->assertStatus(422);
        }
        $this->getJson('/api/v1/finance/uang-masuk/bayar-999', self::KEY)->assertNotFound();
        $this->getJson('/api/v1/finance/uang-masuk/refund-1', self::KEY)->assertNotFound();
        $this->getJson('/api/v1/finance/ringkasan', self::KEY)->assertStatus(422);
        $this->assertSame(['Cash Finance', 'Kas Brankas'], array_column($this->rows('rekening'), 'nama'));
    }

    public function test_only_clients_with_finance_read_may_pull_and_it_is_never_granted_by_default(): void
    {
        $this->getJson('/api/v1/finance/uang-masuk', self::KEY)->assertOk();
        $this->getJson('/api/v1/finance/uang-masuk')->assertUnauthorized();
        config(['services.billing_api.permissions' => null]);
        $this->getJson('/api/v1/finance/uang-masuk', self::KEY)->assertForbidden();
        $this->assertNotContains('finance.read', ApiClientService::defaultPermissions());

        config(['services.billing_api.permissions' => 'finance.read', 'services.finance_api.per_minute' => 2]);
        $this->getJson('/api/v1/finance/rekening', self::KEY);
        $this->getJson('/api/v1/finance/rekening', self::KEY);
        $this->getJson('/api/v1/finance/rekening', self::KEY)->assertStatus(429);
        $this->postJson('/api/v1/finance/uang-masuk', [], self::KEY)->assertStatus(405);
    }

    public function test_reading_changes_no_data(): void
    {
        [, [$billing]] = $this->customerWithBills();
        $this->pay($billing, 150000);
        DB::enableQueryLog();
        foreach (['uang-masuk', 'uang-keluar', 'rekening', 'ringkasan?dari=2026-11-01&sampai=2026-11-30'] as $path) {
            $this->getJson('/api/v1/finance/'.$path, self::KEY)->assertOk();
        }
        $writes = array_filter(array_column(DB::getQueryLog(), 'query'), fn ($q) => ! preg_match('/^\s*(select|pragma)/i', $q) && ! str_contains($q, '"cache"'));
        $this->assertSame([], array_values($writes));
    }
}
