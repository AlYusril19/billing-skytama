<?php

namespace Tests\Feature;

use App\Models\Billing;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/** Tombol invoice mencetak langsung (popup print) lewat iframe, bukan membuka tab baru. */
class InvoicePrintButtonTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    public function test_invoice_buttons_print_in_place_instead_of_new_tab(): void
    {
        $user = $this->makeUser();
        $service = $this->makeService($this->makeCustomer(), $user);
        $period = $this->makePeriod($user);
        $billing = Billing::create([
            'billing_period_id' => $period->id, 'customer_id' => $service->customer_id,
            'customer_service_id' => $service->id, 'invoice_number' => 'INV-PRINT-1',
            'customer_name' => 'X', 'service_number' => $service->service_number, 'package_name' => 'Paket',
            'monthly_price' => 100000, 'total_amount' => 100000, 'due_date' => now()->toDateString(),
            'status' => 'unpaid', 'created_by' => $user->id, 'updated_by' => $user->id,
        ]);
        $invoiceUrl = preg_quote(e(route('billings.invoice', $billing)), '#');

        foreach ([route('billings.show', $billing), route('billings.index')] as $page) {
            $html = $this->actingAs($user)->get($page)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('#<a href="'.$invoiceUrl.'"[^>]*data-print-frame#', $html, $page);
            $this->assertDoesNotMatchRegularExpression('#<a href="'.$invoiceUrl.'"[^>]*target="_blank"#', $html, $page);
            $this->assertStringContainsString('assets/js/print-frame.js', $html);
        }

        // Halaman invoice sendiri tetap bisa dibuka (dipakai iframe cetak & Ctrl-klik).
        $this->actingAs($user)->get(route('billings.invoice', $billing))->assertOk()->assertSee('INV-PRINT-1');
    }

    public function test_invoice_shows_payment_dates(): void
    {
        $user = $this->makeUser();
        $service = $this->makeService($this->makeCustomer(), $user);
        $billing = Billing::create([
            'billing_period_id' => $this->makePeriod($user)->id, 'customer_id' => $service->customer_id,
            'customer_service_id' => $service->id, 'invoice_number' => 'INV-PAID-1',
            'customer_name' => 'X', 'service_number' => $service->service_number, 'package_name' => 'Paket',
            'monthly_price' => 100000, 'total_amount' => 100000, 'due_date' => '2026-12-10',
            'status' => 'paid', 'paid_at' => '2026-12-12 09:00:00', 'created_by' => $user->id, 'updated_by' => $user->id,
        ]);
        foreach ([['2026-12-12', 60000], ['2026-12-05', 40000]] as [$date, $amount]) {
            Payment::create(['billing_id' => $billing->id, 'amount' => $amount, 'payment_date' => $date,
                'payment_method' => 'cash', 'created_by' => $user->id]);
        }

        $this->actingAs($user)->get(route('billings.invoice', $billing))->assertOk()
            ->assertSeeInOrder(['Jatuh Tempo', '10-12-2026', 'Tanggal Bayar', '12-12-2026'])
            // cicilan diurutkan dari tanggal paling awal
            ->assertSeeInOrder(['Riwayat Pembayaran', '05-12-2026', 'Rp 40.000', '12-12-2026', 'Rp 60.000', 'Total Dibayar', 'Rp 100.000'], false)
            ->assertSee('LUNAS')
            // sudah lunas: instruksi transfer tidak ditampilkan
            ->assertDontSee('Cara Pembayaran');
    }
}
