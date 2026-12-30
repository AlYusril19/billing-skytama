<?php

namespace Tests\Feature\Network;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\CustomerService;
use App\Models\NetworkAction;
use App\Models\NetworkActionLog;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Network\NetworkActionService;
use App\Services\Payment\PaymentService;
use Spatie\Permission\PermissionRegistrar;

/**
 * Phase 11 — suspend / restore lewat router: persetujuan, eksekusi,
 * verifikasi, retry, idempotensi, dan aturan bisnis.
 */
class NetworkActionTest extends NetworkTestCase
{
    public function test_suspend_from_review_isolates_kicks_verifies_then_changes_status(): void
    {
        $router = $this->makeRouter();
        $service = $this->mappedService($router, 'budi');
        $this->generateOverdueBillings();

        $this->post(route('billings.suspension-review.process'), [
            'action' => 'suspend',
            'service_ids' => [$service->id],
        ])->assertRedirect()->assertSessionHas('success');

        $action = NetworkAction::sole();
        $this->assertSame(NetworkAction::STATUS_SUCCEEDED, $action->status);
        $this->assertNotNull($action->verified_at);
        $this->assertSame('suspension_review', $action->source);
        $this->assertSame($this->user->id, $action->approved_by);
        $this->assertEquals(150000, $action->billing_snapshot['outstanding']);
        $this->assertSame('10M', $action->before_state['profile']);
        $this->assertSame('expired', $action->after_state['profile']);

        $this->assertSame('expired', $this->fake->secret($router, 'budi')['profile']);
        $this->assertSame([], $this->fake->sessions($router, 'budi'));
        $this->assertSame(['/ppp/secret/set', '/ppp/active/remove'], $this->fake->writes($router));

        $service->refresh();
        $this->assertSame(CustomerService::STATUS_SUSPENDED, $service->status);
        $this->assertSame('10M', $service->connection->original_profile);
        $this->assertSame('isolated', $service->connection->networkState());

        foreach (['network.action_requested', 'network.action_approved', 'network.action_succeeded', 'billing.suspension'] as $event) {
            $this->assertTrue(AuditLog::where('event', $event)->exists(), $event);
        }
        $this->assertGreaterThanOrEqual(5, NetworkActionLog::where('network_action_id', $action->id)->count());
    }

    public function test_isolated_client_may_reconnect_with_expired_profile(): void
    {
        $router = $this->makeRouter();
        $service = $this->mappedService($router, 'citra');
        $this->fake->reconnectAfterKick = true;

        $action = app(NetworkActionService::class)->request($service, 'suspend', ['auto_approve' => true]);

        $this->assertSame(NetworkAction::STATUS_SUCCEEDED, $action->status);
        $this->assertCount(1, $this->fake->sessions($router, 'citra'), 'sesi baru dengan profile isolir boleh ada');
    }

    public function test_disable_method_when_router_has_no_isolation_profile(): void
    {
        $router = $this->makeRouter(['isolation_profile' => null]);
        $service = $this->mappedService($router, 'dodi');
        $this->fake->reconnectAfterKick = true; // tidak boleh tersambung lagi karena disabled

        $action = app(NetworkActionService::class)->request($service, 'suspend', ['auto_approve' => true]);

        $this->assertSame(NetworkAction::METHOD_DISABLE, $action->method);
        $this->assertSame(NetworkAction::STATUS_SUCCEEDED, $action->status);
        $this->assertSame('true', $this->fake->secret($router, 'dodi')['disabled']);
        $this->assertSame([], $this->fake->sessions($router, 'dodi'));
    }

    public function test_router_down_is_never_success_and_is_retried_then_failed(): void
    {
        $router = $this->makeRouter();
        $service = $this->mappedService($router, 'eko');
        $this->fake->down[$router->id] = 'Tidak dapat terhubung ke router (timeout)';

        $action = app(NetworkActionService::class)->request($service, 'suspend', ['auto_approve' => true]);

        $this->assertSame(NetworkAction::STATUS_APPROVED, $action->status);
        $this->assertSame(1, $action->attempts);
        $this->assertNotNull($action->next_attempt_at);
        $this->assertSame(CustomerService::STATUS_ACTIVE, $service->fresh()->status);

        foreach ([2, 3] as $attempt) {
            $this->travel(10)->minutes();
            app(NetworkActionService::class)->recover();
            $this->assertSame($attempt, $action->fresh()->attempts);
        }

        $action->refresh();
        $this->assertSame(NetworkAction::STATUS_FAILED, $action->status);
        $this->assertStringContainsString('timeout', $action->error);
        $this->assertSame(CustomerService::STATUS_ACTIVE, $service->fresh()->status);
        $this->assertSame('10M', $this->fake->secret($router, 'eko')['profile']);

        $alert = UserNotification::where('type', 'network_action.failed')->where('user_id', $this->user->id)->sole();
        $this->assertNull($alert->archived_at);

        // Ulangi setelah router hidup kembali → tindakan baru, berhasil.
        unset($this->fake->down[$router->id]);
        $this->post(route('network.actions.retry', $action))->assertRedirect();

        $retry = NetworkAction::where('retry_of_id', $action->id)->sole();
        $this->assertSame(NetworkAction::STATUS_SUCCEEDED, $retry->status);
        $this->assertSame(CustomerService::STATUS_SUSPENDED, $service->fresh()->status);
        $this->assertNotNull($alert->fresh()->archived_at, 'Peringatan gagal pindah ke Riwayat setelah berhasil.');
    }

    public function test_router_rejection_fails_without_retry(): void
    {
        $router = $this->makeRouter();
        $service = $this->mappedService($router, 'fani');

        // Secret dihapus di router setelah dipetakan.
        $this->fake->state[$router->id]['secrets'] = [];

        $action = app(NetworkActionService::class)->request($service, 'suspend', ['auto_approve' => true]);

        $this->assertSame(NetworkAction::STATUS_FAILED, $action->status);
        $this->assertSame(1, $action->attempts);
        $this->assertStringContainsString('tidak ditemukan', $action->error);
        $this->assertSame(CustomerService::STATUS_ACTIVE, $service->fresh()->status);
        $this->assertFalse($service->fresh()->connection->secret_exists);
    }

    public function test_verification_mismatch_is_failure_not_success(): void
    {
        $router = $this->makeRouter();
        $service = $this->mappedService($router, 'gita');
        $this->fake->ignoreWrites = true;

        $action = app(NetworkActionService::class)->request($service, 'suspend', ['auto_approve' => true]);

        $this->assertSame(NetworkAction::STATUS_FAILED, $action->status);
        $this->assertStringStartsWith('Verifikasi gagal', $action->error);
        $this->assertNull($action->verified_at);
        $this->assertSame(CustomerService::STATUS_ACTIVE, $service->fresh()->status);
    }

    public function test_requests_are_idempotent_and_already_isolated_secret_is_not_rewritten(): void
    {
        $router = $this->makeRouter();
        $service = $this->mappedService($router, 'hana', online: false, profile: 'expired');
        $actions = app(NetworkActionService::class);

        $first = $actions->request($service, 'suspend');
        $second = $actions->request($service, 'suspend');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, NetworkAction::count());
        $this->assertSame(NetworkAction::STATUS_PENDING_APPROVAL, $first->status);

        $done = $actions->approve($first);

        $this->assertSame(NetworkAction::STATUS_SUCCEEDED, $done->status);
        $this->assertSame([], $this->fake->writes($router), 'tidak ada perintah tulis');
        $this->assertSame(CustomerService::STATUS_SUSPENDED, $service->fresh()->status);

        // Persetujuan ganda ditolak.
        $this->expectException(\DomainException::class);
        $actions->approve($first);
    }

    public function test_tolerance_granted_after_request_cancels_execution(): void
    {
        $router = $this->makeRouter();
        $service = $this->mappedService($router, 'indra');
        $actions = app(NetworkActionService::class);

        $action = $actions->request($service, 'suspend');
        $service->update(['suspension_tolerance_until' => now()->addDays(7)->toDateString()]);

        $action = $actions->approve($action);

        $this->assertSame(NetworkAction::STATUS_CANCELLED, $action->status);
        $this->assertStringContainsString('toleransi', $action->error);
        $this->assertSame([], $this->fake->writes($router));
        $this->assertSame(CustomerService::STATUS_ACTIVE, $service->fresh()->status);
    }

    public function test_restore_needs_full_payment_or_reason_and_never_happens_automatically(): void
    {
        $router = $this->makeRouter();
        $service = $this->mappedService($router, 'joko');
        $this->generateOverdueBillings();
        app(NetworkActionService::class)->request($service, 'suspend', ['auto_approve' => true]);
        $this->assertSame(CustomerService::STATUS_SUSPENDED, $service->fresh()->status);

        $billing = Billing::sole();
        $payments = app(PaymentService::class);

        // Bayar sebagian → masih menunggak, tidak bisa restore tanpa alasan.
        $payments->record($billing, ['amount' => 50000, 'payment_date' => today()->toDateString()], $this->user->id);
        $this->get(route('network.restore-review'))->assertOk()->assertSee('Masih menunggak');

        $this->post(route('network.restore-review.process'), ['service_ids' => [$service->id]])
            ->assertSessionHas('error');
        $this->assertSame(1, NetworkAction::count());

        // Lunas → tetap suspend sampai admin menyetujui restore.
        $payments->record($billing->fresh(), ['amount' => 100000, 'payment_date' => today()->toDateString()], $this->user->id);
        $this->assertSame(CustomerService::STATUS_SUSPENDED, $service->fresh()->status);
        $this->assertSame('expired', $this->fake->secret($router, 'joko')['profile']);

        $this->post(route('network.restore-review.process'), ['service_ids' => [$service->id]])
            ->assertSessionHas('success');

        $restore = NetworkAction::where('type', 'restore')->sole();
        $this->assertSame(NetworkAction::STATUS_SUCCEEDED, $restore->status);
        $this->assertSame('10M', $this->fake->secret($router, 'joko')['profile']);
        $this->assertSame(CustomerService::STATUS_ACTIVE, $service->fresh()->status);
    }

    public function test_restore_override_with_reason_is_recorded(): void
    {
        $router = $this->makeRouter();
        $service = $this->mappedService($router, 'kiki');
        $this->generateOverdueBillings();
        app(NetworkActionService::class)->request($service, 'suspend', ['auto_approve' => true]);

        $this->post(route('network.restore-review.process'), [
            'service_ids' => [$service->id],
            'reason' => 'Janji bayar tanggal 30',
        ])->assertSessionHas('success');

        $restore = NetworkAction::where('type', 'restore')->sole();
        $this->assertSame('Janji bayar tanggal 30', $restore->reason);
        $this->assertTrue($restore->billing_snapshot['override']);
        $this->assertSame(CustomerService::STATUS_ACTIVE, $service->fresh()->status);
    }

    public function test_actions_go_to_the_router_each_service_is_mapped_to(): void
    {
        $routerA = $this->makeRouter(['name' => 'POP-A']);
        $routerB = $this->makeRouter(['name' => 'POP-B']);
        $serviceA = $this->mappedService($routerA, 'pelanggan-a');
        $serviceB = $this->mappedService($routerB, 'pelanggan-b');

        // Username sama di router lain tidak boleh tersentuh.
        $this->fake->addSecret($routerB, 'pelanggan-a', '20M');

        app(NetworkActionService::class)->request($serviceA, 'suspend', ['auto_approve' => true]);

        $this->assertSame('expired', $this->fake->secret($routerA, 'pelanggan-a')['profile']);
        $this->assertSame('20M', $this->fake->secret($routerB, 'pelanggan-a')['profile']);
        $this->assertSame([], $this->fake->writes($routerB));
        $this->assertSame(CustomerService::STATUS_ACTIVE, $serviceB->fresh()->status);

        app(NetworkActionService::class)->request($serviceB, 'suspend', ['auto_approve' => true]);
        $this->assertSame('expired', $this->fake->secret($routerB, 'pelanggan-b')['profile']);
        $this->assertSame($routerB->id, NetworkAction::latest('id')->first()->network_router_id);
    }

    public function test_unmapped_services_keep_old_suspend_behaviour_unless_mapping_is_required(): void
    {
        $service = $this->makeService($this->makeCustomer(), $this->user);
        $this->generateOverdueBillings();

        config(['services.routeros.require_mapping' => true]);
        $this->post(route('billings.suspension-review.process'), ['action' => 'suspend', 'service_ids' => [$service->id]])
            ->assertSessionHas('error');
        $this->assertSame(CustomerService::STATUS_ACTIVE, $service->fresh()->status);

        config(['services.routeros.require_mapping' => false]);
        $this->post(route('billings.suspension-review.process'), ['action' => 'suspend', 'service_ids' => [$service->id]])
            ->assertSessionHas('success');
        $this->assertSame(CustomerService::STATUS_SUSPENDED, $service->fresh()->status);
        $this->assertSame(0, NetworkAction::count());
    }

    public function test_unmapped_service_can_be_restored_directly_from_restore_review(): void
    {
        $service = $this->makeService($this->makeCustomer(), $this->user);
        $this->generateOverdueBillings();
        $this->post(route('billings.suspension-review.process'), ['action' => 'suspend', 'service_ids' => [$service->id]]);
        $this->assertSame(CustomerService::STATUS_SUSPENDED, $service->fresh()->status);

        // Nilai hitungan review (restore_outstanding, dll.) tidak boleh ikut di-UPDATE.
        $this->post(route('network.restore-review.process'), [
            'service_ids' => [$service->id],
            'reason' => 'Janji bayar',
        ])->assertSessionHas('success');

        $this->assertSame(CustomerService::STATUS_ACTIVE, $service->fresh()->status);
        $this->assertSame(0, NetworkAction::count());
    }

    public function test_status_of_mapped_service_cannot_be_flipped_in_the_service_form(): void
    {
        $router = $this->makeRouter();
        $service = $this->mappedService($router, 'lina');

        $this->put(route('customers.services.update', [$service->customer_id, $service]), [
            'service_package_id' => $service->service_package_id,
            'activation_date' => '2026-11-01',
            'billing_start_date' => '2026-11-01',
            'billing_day' => 1,
            'monthly_price' => 150000,
            'status' => 'suspended',
        ])->assertSessionHasErrors('status');

        $this->assertSame(CustomerService::STATUS_ACTIVE, $service->fresh()->status);
    }

    public function test_archiving_customer_requests_suspend_that_waits_for_approval(): void
    {
        $router = $this->makeRouter();
        $service = $this->mappedService($router, 'maya');

        $this->delete(route('customers.destroy', $service->customer_id))->assertRedirect();

        $action = NetworkAction::sole();
        $this->assertSame('archive', $action->source);
        $this->assertSame(NetworkAction::STATUS_PENDING_APPROVAL, $action->status);
        $this->assertSame([], $this->fake->writes($router));

        $done = app(NetworkActionService::class)->approve($action);
        $this->assertSame(NetworkAction::STATUS_SUCCEEDED, $done->status);
        $this->assertSame(CustomerService::STATUS_TERMINATED, $service->fresh()->status);
        $this->assertSame('expired', $this->fake->secret($router, 'maya')['profile']);
    }

    public function test_operator_can_request_but_not_approve(): void
    {
        $router = $this->makeRouter();
        $service = $this->mappedService($router, 'nana');
        $this->generateOverdueBillings();
        app(NetworkActionService::class)->request($service, 'suspend', ['auto_approve' => true]);

        app(PaymentService::class)->record(Billing::sole(), ['amount' => 150000, 'payment_date' => today()->toDateString()], $this->user->id);

        $operator = User::factory()->withBillingRole('operator')->create();
        $this->actingAs($operator);

        $this->get(route('network.dashboard'))->assertOk();
        $this->post(route('network.restore-review.process'), ['service_ids' => [$service->id]])->assertSessionHas('success');

        $restore = NetworkAction::where('type', 'restore')->sole();
        $this->assertSame(NetworkAction::STATUS_PENDING_APPROVAL, $restore->status);
        $this->assertSame(CustomerService::STATUS_SUSPENDED, $service->fresh()->status);

        $this->post(route('network.actions.approve', $restore))->assertForbidden();
        $this->get(route('network.routers.create'))->assertForbidden();

        $outsider = User::factory()->withBillingRole('operator')->create();
        $outsider->roles()->first()->revokePermissionTo('network.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($outsider->fresh())->get(route('network.dashboard'))->assertForbidden();
    }
}
