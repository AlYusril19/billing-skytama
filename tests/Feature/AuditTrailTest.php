<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\Customer;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\BillingService;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/**
 * Phase 10 — audit trail: pencatatan, isi, dan perlindungan dari manipulasi.
 */
class AuditTrailTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ConfigurationSeeder::class);
        $this->user = $this->makeUser();
        $this->actingAs($this->user);
    }

    public function test_customer_create_and_update_are_recorded_with_before_after_and_masked_nik(): void
    {
        $this->withHeader('User-Agent', 'PHPUnit Browser')->post(route('customers.store'), [
            'name' => 'Budi Audit',
            'phone' => '081234567890',
            'address' => 'Jl. Audit 1',
            'status' => 'prospect',
            'nik' => '3507123456780001',
            'google_maps_url' => 'https://maps.google.com/?q=-7.55,112.47',
        ])->assertSessionHasNoErrors();

        $customer = Customer::where('name', 'Budi Audit')->sole();
        $created = AuditLog::where('event', 'created')->where('module', 'customers')->sole();

        $this->assertSame($this->user->id, $created->user_id);
        $this->assertSame($this->user->name, $created->user_name);
        $this->assertSame('user', $created->actor_type);
        $this->assertSame('127.0.0.1', $created->ip_address);
        $this->assertSame('PHPUnit Browser', $created->user_agent);
        $this->assertSame($customer->id, $created->auditable_id);
        $this->assertSame('Budi Audit', $created->new_values['name']);
        $this->assertSame('350*********0001', $created->new_values['nik']);
        $this->assertArrayNotHasKey('created_by', $created->new_values);

        $this->put(route('customers.update', $customer), [
            'name' => 'Budi Audit',
            'phone' => '081299999999',
            'address' => 'Jl. Audit 1',
            'status' => 'active',
            'nik' => '3507123456780001',
            'google_maps_url' => 'https://maps.google.com/?q=-7.55,112.47',
        ])->assertSessionHasNoErrors();

        $updated = AuditLog::where('event', 'updated')->where('module', 'customers')->sole();
        $this->assertSame(['phone' => '081234567890', 'status' => 'prospect'], $updated->old_values);
        $this->assertSame(['phone' => '081299999999', 'status' => 'active'], $updated->new_values);
    }

    public function test_archive_and_restore_are_recorded(): void
    {
        $customer = $this->makeCustomer();

        $this->delete(route('customers.destroy', $customer));
        $this->patch(route('customers.restore', $customer));

        $this->assertTrue(AuditLog::where('event', 'deleted')->where('auditable_id', $customer->id)->exists());
        $this->assertTrue(AuditLog::where('event', 'restored')->where('auditable_id', $customer->id)->exists());
    }

    public function test_generate_payment_suspension_and_configuration_are_recorded(): void
    {
        $customer = $this->makeCustomer();
        $service = $this->makeService($customer, $this->user);
        $period = $this->makePeriod($this->user);

        app(BillingService::class)->generate($period, $this->user->id);
        $generated = AuditLog::where('event', 'billing.generated')->sole();
        $this->assertSame(1, $generated->new_values['created']);
        $this->assertSame($period->code, $generated->description);

        $billing = Billing::sole();
        $this->post(route('billings.payments.store', $billing), [
            'amount' => (float) $billing->total_amount,
            'payment_date' => today()->toDateString(),
            'payment_method' => 'transfer', 'sender_bank' => 'BRI',
        ])->assertSessionHasNoErrors();

        $payment = AuditLog::where('event', 'payment.recorded')->sole();
        $this->assertSame('unpaid', $payment->old_values['billing_status']);
        $this->assertSame('paid', $payment->new_values['billing_status']);
        $this->assertEquals(0, $payment->new_values['outstanding']);
        $this->assertSame($billing->invoice_number, $payment->description);

        app(BillingService::class)->processSuspensionReview([$service->id], 'suspend');
        $suspension = AuditLog::where('event', 'billing.suspension')->sole();
        $this->assertSame([$service->id], $suspension->meta['service_ids']);
        $this->assertSame('suspended', AuditLog::where('module', 'services')->where('event', 'updated')->latest('id')->first()->new_values['status']);

        $this->put(route('configurations.update'), ['configurations' => ['suspend_after_days' => '21']]);
        $config = AuditLog::where('event', 'configuration.updated')->sole();
        $this->assertSame(['suspend_after_days' => '21'], $config->new_values);
        $this->assertArrayHasKey('suspend_after_days', $config->old_values);
    }

    public function test_audit_logs_cannot_be_modified_or_deleted(): void
    {
        $log = app(AuditLogger::class)->record('test.event', 'customers', description: 'asli');

        try {
            $log->update(['description' => 'palsu']);
            $this->fail('Update model audit seharusnya ditolak.');
        } catch (LogicException) {
        }

        try {
            $log->delete();
            $this->fail('Hapus model audit seharusnya ditolak.');
        } catch (LogicException) {
        }

        // Lapisan database (trigger) — juga menolak query langsung.
        try {
            DB::table('audit_logs')->where('id', $log->id)->update(['description' => 'palsu']);
            $this->fail('UPDATE langsung seharusnya ditolak trigger.');
        } catch (QueryException) {
        }

        try {
            DB::table('audit_logs')->delete();
            $this->fail('DELETE langsung seharusnya ditolak trigger.');
        } catch (QueryException) {
        }

        $this->assertSame('asli', $log->fresh()->description);

        // Tidak ada route untuk mengubah / menghapus catatan.
        $this->put('/audit-logs/'.$log->id)->assertStatus(405);
        $this->delete('/audit-logs/'.$log->id)->assertStatus(405);
    }

    public function test_activity_pages_filter_and_show_changes(): void
    {
        $customer = $this->makeCustomer(['name' => 'Pelanggan Filter']);
        $customer->update(['phone' => '0899']);
        app(AuditLogger::class)->record('auth.login', 'auth', $this->user, meta: ['channel' => 'web']);

        $this->get(route('audit-logs.index', ['module' => 'customers']))
            ->assertOk()
            ->assertSee('Pelanggan Filter')
            ->assertDontSee('Login berhasil');

        $this->get(route('audit-logs.index', ['date_from' => today()->toDateString(), 'date_to' => today()->subDay()->toDateString()]))
            ->assertSessionHasErrors('date_to');

        $updated = AuditLog::where('event', 'updated')->sole();
        $this->get(route('audit-logs.show', $updated))
            ->assertOk()
            ->assertSee('Perubahan Data')
            ->assertSee('0899');

        $this->get(route('audit-logs.logins'))
            ->assertOk()
            ->assertSee('Login berhasil')
            ->assertDontSee('Pelanggan Filter');
    }

    public function test_api_lists_audit_logs_for_permitted_users(): void
    {
        config(['services.billing_api.key' => 'k']);
        $this->makeCustomer(['name' => 'Via API']);

        $this->getJson('/api/v1/audit-logs?module=customers', ['X-API-Key' => 'k'])->assertForbidden();

        $writer = ['X-API-Key' => 'k'];
        config(['services.billing_api.permissions' => 'customers.view,customers.create']);
        $this->postJson('/api/v1/customers', [
            'name' => 'Dari Integrasi', 'phone' => '0811', 'address' => 'Jl. B', 'status' => 'prospect',
            'nik' => '3507000000000003', 'google_maps_url' => 'https://maps.google.com/?q=-7.55,112.47',
        ], $writer)->assertCreated();

        $log = AuditLog::where('description', 'like', 'CUS%')->where('actor_type', 'api_key')->sole();
        $this->assertNull($log->user_id);
        $this->assertSame('API Key', $log->actorLabel());
    }
}
