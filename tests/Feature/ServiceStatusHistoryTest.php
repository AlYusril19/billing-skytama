<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CustomerService;
use App\Models\NetworkAction;
use App\Models\User;
use App\Services\CustomerService\ServiceStatusHistory;
use App\Support\Permissions;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/** Riwayat siapa yang mengaktifkan / suspend / memutus layanan (dari audit trail). */
class ServiceStatusHistoryTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConfigurationSeeder::class);
    }

    public function test_history_shows_who_changed_status_and_from_where(): void
    {
        $sukma = User::factory()->withBillingRole(Permissions::ADMIN)->create(['name' => 'Sukma']);
        $rina = User::factory()->withBillingRole(Permissions::ADMIN)->create(['name' => 'Rina']);
        $customer = $this->makeCustomer();

        $this->actingAs($sukma);
        $service = $this->makeService($customer, $sukma);

        $this->actingAs($rina)->put(route('customers.services.update', [$customer, $service]), [
            'service_package_id' => $service->service_package_id,
            'activation_date' => '2026-11-01',
            'billing_start_date' => '2026-11-01',
            'billing_day' => 1,
            'monthly_price' => 150000,
            'status' => CustomerService::STATUS_SUSPENDED,
        ])->assertSessionHasNoErrors();
        $this->assertSame(CustomerService::STATUS_SUSPENDED, $service->fresh()->status, 'update via form harus berhasil');

        $history = app(ServiceStatusHistory::class)->forServices([$service->fresh()])[$service->id];

        $this->assertSame('active', $history[0]['from']);
        $this->assertSame('suspended', $history[0]['to']);
        $this->assertSame('Rina', $history[0]['actor']);
        $this->assertSame('Edit layanan', $history[0]['via']);
        $this->assertSame('Layanan dibuat', end($history)['via']);
        $this->assertSame('Sukma', end($history)['actor']);

        $this->actingAs($sukma)->get(route('customers.show', $customer))->assertOk()
            ->assertSee('Riwayat status')->assertSee('Rina')->assertSee('Edit layanan')->assertSee('terakhir diubah Rina');
        $this->actingAs($sukma)->get(route('customers.services.index', $customer))->assertOk()->assertSee('Rina');
    }

    public function test_system_change_from_network_action_shows_requester_and_approver(): void
    {
        $requester = User::factory()->withBillingRole(Permissions::ADMIN)->create(['name' => 'Andi']);
        $approver = User::factory()->withBillingRole(Permissions::ADMIN)->create(['name' => 'Bowo']);
        $customer = $this->makeCustomer();
        $service = $this->makeService($customer, $requester);

        NetworkAction::create([
            'uuid' => (string) Str::uuid(), 'customer_service_id' => $service->id, 'type' => NetworkAction::TYPE_SUSPEND,
            'status' => NetworkAction::STATUS_SUCCEEDED, 'source' => 'suspension_review', 'reason' => 'Tunggakan 2 bulan',
            'requested_by' => $requester->id, 'approved_by' => $approver->id, 'approved_at' => now(),
            'finished_at' => now(), 'verified_at' => now(),
        ]);

        // Perubahan oleh proses otomatis (tanpa user login) → actor sistem.
        auth()->logout();
        request()->attributes->set('audit_system', true);
        $service->update(['status' => CustomerService::STATUS_SUSPENDED]);

        $entry = app(ServiceStatusHistory::class)->forServices([$service])[$service->id][0];
        $this->assertSame('Sistem (otomatis)', $entry['actor']);
        $this->assertStringStartsWith('Tindakan jaringan MikroTik #', $entry['via']);
        $this->assertSame('Andi', $entry['network']['requested_by']);
        $this->assertSame('Bowo', $entry['network']['approved_by']);
        $this->assertSame('Tunggakan 2 bulan', $entry['note']);
        $this->assertTrue(AuditLog::where('actor_type', 'system')->exists());
    }
}
