<?php

namespace Tests\Feature;

use App\Models\Billing;
use App\Services\Billing\BillingService;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/** Setelah mencatat pembayaran, petugas kembali ke halaman daftar yang sama (App\Support\BillingListReturn). */
class PaymentListReturnTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConfigurationSeeder::class);
        $user = $this->makeUser();
        $this->actingAs($user);
        for ($i = 0; $i < 21; $i++) { // 20 per halaman: halaman 2 berisi satu tagihan
            $this->makeService($this->makeCustomer(), $user);
        }
        app(BillingService::class)->generate($this->makePeriod($user));
    }

    private function pay(Billing $billing, array $extra = [])
    {
        return $this->post(route('billings.payments.store', $billing), $extra + [
            'amount' => $billing->outstandingAmount(), 'payment_date' => today()->toDateString(), 'payment_method' => 'cash',
        ]);
    }

    public static function lists(): array
    {
        return [
            'daftar billing' => ['billings.index', ['page' => 2]],
            'piutang' => ['billings.receivables', ['page' => 2]],
            'umur piutang' => ['billings.receivable-aging', ['search' => 'a']],
        ];
    }

    #[DataProvider('lists')]
    public function test_payment_returns_to_the_same_list_page(string $route, array $query): void
    {
        $list = route($route, $query);
        $billing = Billing::query()->oldest('id')->first();
        $this->get($list)->assertOk();

        $this->get(route('billings.payments.create', $billing), ['referer' => $list])->assertOk()
            ->assertSee('name="return_to" value="'.e($list).'"', false)
            ->assertSee('href="'.e($list).'"', false);

        $this->pay($billing, ['return_to' => $list])->assertRedirect($list)
            ->assertSessionHas('receipt_payment_id');
        $this->assertStringContainsString($billing->invoice_number, session('success'));
    }

    public function test_customer_lists_return_and_offer_the_receipt(): void
    {
        $billing = Billing::query()->first();
        foreach (['customers.outstanding', 'customers.billing-history'] as $route) {
            $list = route($route, $billing->customer);
            $this->get(route('billings.payments.create', $billing), ['referer' => $list])->assertSee(e($list), false);
        }
        $this->pay($billing, ['return_to' => $list])->assertRedirect($list);
        $this->get($list)->assertOk()->assertSee('Cetak Kwitansi 58mm');
    }

    public function test_last_bill_on_last_page_falls_back_to_the_previous_page_with_its_message(): void
    {
        $list = route('billings.index', ['status' => 'unpaid', 'page' => 2]);
        $billing = Billing::query()->orderByDesc('due_date')->orderByDesc('id')->get()->last();
        $this->get($list)->assertOk()->assertSee($billing->invoice_number);

        $this->pay($billing, ['return_to' => $list])->assertRedirect($list);
        $this->get($list)->assertRedirect(route('billings.index', ['status' => 'unpaid', 'page' => 1]));
        $this->get(route('billings.index', ['status' => 'unpaid', 'page' => 1]))->assertOk()
            ->assertSee('Cetak Kwitansi 58mm')->assertSee($billing->invoice_number);
    }

    public function test_validation_error_keeps_the_return_page(): void
    {
        $list = route('billings.index', ['page' => 2]);
        $billing = Billing::query()->first();
        $form = route('billings.payments.create', $billing);

        $this->from($form)->pay($billing, ['amount' => 0, 'return_to' => $list])->assertRedirect($form)->assertSessionHasErrors('amount');
        $this->get($form, ['referer' => $form])->assertSee('name="return_to" value="'.e($list).'"', false);
    }

    public function test_detail_page_links_back_to_the_last_list_and_payment_from_detail_stays_there(): void
    {
        $billing = Billing::query()->first();
        $show = route('billings.show', $billing);
        $this->get($show)->assertOk()->assertDontSee('Kembali ke Daftar');

        $list = route('billings.index', ['page' => 2, 'status' => 'unpaid']);
        $this->get($list)->assertOk();
        $this->get($show)->assertSee('Kembali ke Daftar')->assertSee(e($list), false);

        $this->get(route('billings.payments.create', $billing), ['referer' => $show])->assertDontSee('name="return_to"', false);
        $this->pay($billing)->assertRedirect($show);
    }

    public function test_other_addresses_are_ignored(): void
    {
        foreach (['https://jahat.example/billings', url('/').'.jahat.example/billings', '//jahat.example', route('customers.index'), url('/tidak-ada'), ['x']] as $url) {
            $billing = Billing::query()->unpaid()->first();
            $this->pay($billing, ['return_to' => $url])->assertRedirect(route('billings.show', $billing));
        }
    }
}
