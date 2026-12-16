<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Services\Billing\BillingService;
use App\Services\Configuration\ConfigurationService;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/** Jatuh tempo = tanggal tagihan + due_after_days; tagihan tetap terbit di tanggal tagihan dengan nominal sama. */
class DueAfterDaysTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConfigurationSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_due_date_is_billing_date_plus_configured_days_and_late_only_after_it(): void
    {
        $user = $this->makeUser();
        $this->makeService($this->makeCustomer(), $user);
        app(ConfigurationService::class)->set('due_after_days', '5');
        $this->actingAs($user);

        app(BillingService::class)->generate($this->makePeriod($user)); // tanggal tagihan 10 Nov

        $billing = Billing::sole();
        $this->assertSame('2026-11-15', $billing->due_date->toDateString());
        $this->assertSame('150000.00', (string) $billing->total_amount, 'nominal tidak berubah');

        Carbon::setTestNow('2026-11-15 20:00');
        $this->assertFalse($billing->fresh()->isOverdue(), 'tanggal jatuh tempo masih tepat waktu');
        Carbon::setTestNow('2026-11-16 08:00');
        $this->assertTrue($billing->fresh()->isOverdue());
    }

    public function test_default_zero_keeps_due_date_on_billing_date(): void
    {
        $user = $this->makeUser();
        $this->makeService($this->makeCustomer(), $user);
        $this->actingAs($user);

        app(BillingService::class)->generate($this->makePeriod($user));

        $this->assertSame('2026-11-10', Billing::sole()->due_date->toDateString());
    }

    public function test_changing_setting_shifts_only_unpaid_regular_billings(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user);
        $period = $this->makePeriod($user);
        $make = function (string $status, string $type) use ($user, $period) {
            $service = $this->makeService($this->makeCustomer(), $user);

            return Billing::create([
                'billing_period_id' => $period->id, 'customer_id' => $service->customer_id,
                'customer_service_id' => $service->id, 'invoice_number' => 'INV-'.$status.'-'.$type,
                'billing_type' => $type, 'customer_name' => 'X', 'service_number' => $service->service_number,
                'package_name' => 'Paket', 'monthly_price' => 150000, 'total_amount' => 150000,
                'due_date' => '2026-11-05', 'status' => $status, 'created_by' => $user->id, 'updated_by' => $user->id,
            ]);
        };
        $unpaid = $make('unpaid', Billing::TYPE_REGULAR);
        $unpaidProrate = $make('unpaid', Billing::TYPE_PRORATE);
        $paid = $make('paid', Billing::TYPE_REGULAR);
        $final = $make('unpaid', Billing::TYPE_FINAL);

        $this->put(route('configurations.update'), ['configurations' => ['due_after_days' => '10']])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Konfigurasi berhasil diperbarui. Jatuh tempo 2 tagihan belum lunas ikut disesuaikan.');

        $this->assertSame('2026-11-15', $unpaid->fresh()->due_date->toDateString());
        $this->assertSame('2026-11-15', $unpaidProrate->fresh()->due_date->toDateString());
        $this->assertSame('2026-11-05', $paid->fresh()->due_date->toDateString());
        $this->assertSame('2026-11-05', $final->fresh()->due_date->toDateString());
        $this->assertSame('150000.00', (string) $unpaid->fresh()->total_amount);
        $this->assertTrue(AuditLog::where('event', 'billing.due_dates_shifted')->exists());

        // Dikembalikan: tagihan kembali ke tanggal semula; menyimpan tanpa perubahan tidak menggeser lagi.
        $this->put(route('configurations.update'), ['configurations' => ['due_after_days' => '0']]);
        $this->assertSame('2026-11-05', $unpaid->fresh()->due_date->toDateString());
        $this->put(route('configurations.update'), ['configurations' => ['due_after_days' => '0']]);
        $this->assertSame('2026-11-05', $unpaid->fresh()->due_date->toDateString());

        $this->put(route('configurations.update'), ['configurations' => ['due_after_days' => '29']])
            ->assertSessionHasErrors('configurations.due_after_days');
    }

    public function test_service_starting_after_billing_date_gets_same_grace(): void
    {
        $user = $this->makeUser();
        app(ConfigurationService::class)->set('due_after_days', '10');
        app(ConfigurationService::class)->set('prorate_enabled', '1');
        $service = $this->makeService($this->makeCustomer(), $user);
        $service->updateQuietly(['activation_date' => '2026-11-20']);
        $this->actingAs($user);

        app(BillingService::class)->generate($this->makePeriod($user));

        $billing = Billing::where('customer_service_id', $service->id)->first();
        $this->assertNotNull($billing);
        $this->assertSame('2026-11-30', $billing->due_date->toDateString(), 'hari pertama layanan + 10 hari');
    }
}
