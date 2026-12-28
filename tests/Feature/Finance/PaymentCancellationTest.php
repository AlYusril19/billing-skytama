<?php

namespace Tests\Feature\Finance;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\Payment;
use App\Models\PaymentCancellation;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Billing\BillingService;
use App\Services\Payment\PaymentService;
use App\Support\Permissions;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\Feature\Concerns\FakesGudang;
use Tests\TestCase;

/**
 * Pembatalan pembayaran salah input: hanya input manual. Pelanggan biasa langsung oleh admin, mitra disetujui superadmin / owner.
 */
class PaymentCancellationTest extends TestCase
{
    use CreatesBillingData, FakesGudang, RefreshDatabase;

    private User $admin;

    private User $owner;

    private Billing $billing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeGudang();
        $this->seed(ConfigurationSeeder::class);

        $this->admin = User::factory()->withBillingRole(Permissions::ADMIN)->create(['name' => 'Admin Kantor']);
        Permission::findOrCreate('payments.cancel-approve', 'web');
        Role::findOrCreate('owner', 'web')->syncPermissions(['payments.view', 'billings.view', 'payments.cancel-approve']);
        $this->owner = User::factory()->withBillingRole('owner')->create(['name' => 'Owner']);

        $creator = $this->makeUser();
        $this->makeService($this->makeCustomer(), $creator);
        app(BillingService::class)->generate($this->makePeriod($creator), $creator->id);
        $this->billing = Billing::sole(); // 150.000
    }

    private function pay(float $amount, string $method = 'transfer'): Payment
    {
        return app(PaymentService::class)->record($this->billing->fresh(), [
            'amount' => $amount, 'payment_date' => now()->toDateString(), 'payment_method' => $method,
            'sender_bank' => 'bca', 'sender_account_name' => 'Pelanggan', 'reference_number' => 'REF-'.$amount,
        ], $this->admin->id);
    }

    public function test_admin_cancels_regular_customer_payment_without_approval(): void
    {
        $payment = $this->pay(150000);

        $this->actingAs($this->admin)->get(route('payments.cancel', $payment))->assertOk()
            ->assertSee('Batalkan transaksi')->assertDontSee('superadmin / owner');
        $this->post(route('payments.cancel.store', $payment), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('payments.cancel.store', $payment), ['reason' => 'Tercatat dobel'])
            ->assertRedirect(route('billings.show', $this->billing))->assertSessionHas('success');

        $request = PaymentCancellation::sole();
        $this->assertSame(['approved', $this->admin->id], [$request->status, $request->decided_by]);
        $this->assertNull(Payment::find($payment->id));
        $this->assertSame(Billing::STATUS_UNPAID, $this->billing->fresh()->status);
        $this->assertTrue(AuditLog::where('event', 'payment.cancelled')->exists());
        $this->assertFalse(UserNotification::where('user_id', $this->owner->id)->exists());
    }

    public function test_admin_decides_old_pending_request_of_regular_customer(): void
    {
        $payment = $this->pay(150000);
        $this->makeMitra($this->billing->customer); // menunggu, seperti permintaan sebelum aturan ini
        $this->actingAs($this->admin)->post(route('payments.cancel.store', $payment), ['reason' => 'Tercatat dobel']);
        $request = PaymentCancellation::sole();
        $this->get(route('payment-cancellations.index'))->assertOk()->assertDontSee(route('payment-cancellations.approve', $request), false);

        // Paket mitra yang sudah dihapus tetap terhitung mitra.
        $this->billing->customerService->package->delete();
        $this->post(route('payment-cancellations.approve', $request))->assertForbidden();
        $this->billing->customerService->package()->withTrashed()->sole()->restore();

        $this->billing->customerService->fresh()->package->catalog->update(['service_type' => 'broadband']);
        $this->get(route('payment-cancellations.index'))->assertOk()->assertSee(route('payment-cancellations.approve', $request), false);
        $this->post(route('payment-cancellations.approve', $request))->assertSessionHas('success');
        $this->assertNull(Payment::find($payment->id));
    }

    public function test_admin_requests_and_owner_approves_mitra_cancellation_reopening_bill(): void
    {
        $this->makeMitra($this->billing->customer);
        $payment = $this->pay(150000);
        $this->assertSame(Billing::STATUS_PAID, $this->billing->fresh()->status);

        $this->assertFalse($this->admin->can('payments.cancel-approve')); // admin bukan penyetuju

        // Admin: tombol di detail tagihan → form alasan.
        $this->actingAs($this->admin);
        $this->get(route('billings.show', $this->billing))->assertOk()->assertSee(route('payments.cancel', $payment), false);
        $this->get(route('payments.cancel', $payment))->assertOk()->assertSee('Ajukan pembatalan');
        $this->post(route('payments.cancel.store', $payment), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('payments.cancel.store', $payment), ['reason' => 'Tercatat dobel di tagihan ini'])
            ->assertRedirect(route('billings.show', $this->billing))->assertSessionHas('success');

        $request = PaymentCancellation::sole();
        $this->assertSame('pending', $request->status);
        $this->assertNotNull(Payment::find($payment->id)); // belum dihapus sebelum disetujui
        $this->post(route('payments.cancel.store', $payment), ['reason' => 'Ajukan lagi'])->assertSessionHas('error');
        $this->get(route('billings.show', $this->billing))->assertSee('Pembatalan diajukan');

        // Admin tidak bisa menyetujui sendiri.
        $this->post(route('payment-cancellations.approve', $request))->assertForbidden();
        $this->post(route('payment-cancellations.reject', $request), ['decision_note' => 'coba'])->assertForbidden();

        // Owner diberi tugas persetujuan di Notification Center.
        $this->assertTrue(UserNotification::where('user_id', $this->owner->id)->exists());

        // Owner: tolak wajib alasan, lalu setujui.
        $this->actingAs($this->owner);
        $this->get(route('payment-cancellations.index'))->assertOk()->assertSee($this->billing->invoice_number)->assertSee('Tercatat dobel');
        $this->post(route('payment-cancellations.reject', $request), [])->assertSessionHasErrors('decision_note');
        $this->post(route('payment-cancellations.approve', $request))->assertSessionHas('success');

        $request->refresh();
        $this->assertSame('approved', $request->status);
        $this->assertSame($this->owner->id, $request->decided_by);
        $this->assertSame('REF-150000', $request->payment_snapshot['reference_number']);
        $this->assertNull(Payment::find($payment->id));
        $billing = $this->billing->fresh();
        $this->assertSame(Billing::STATUS_UNPAID, $billing->status);
        $this->assertNull($billing->paid_at);
        $this->assertSame(150000.0, $billing->outstandingAmount());
        $this->assertTrue(AuditLog::where('event', 'payment.cancelled')->exists());

        // Sudah diputuskan: tidak bisa diputuskan lagi.
        $this->post(route('payment-cancellations.approve', $request))->assertSessionHas('error');
    }

    public function test_partial_cancel_keeps_other_payment_and_reject_keeps_payment(): void
    {
        $this->makeMitra($this->billing->customer);
        $first = $this->pay(100000);
        $second = $this->pay(50000);
        $this->assertSame(Billing::STATUS_PAID, $this->billing->fresh()->status);

        $this->actingAs($this->admin)->post(route('payments.cancel.store', $first), ['reason' => 'Salah nominal, harusnya 1 kali']);
        $this->actingAs($this->owner)->post(route('payment-cancellations.reject', PaymentCancellation::sole()), ['decision_note' => 'Uang sudah masuk mutasi'])
            ->assertSessionHas('success');
        $this->assertNotNull(Payment::find($first->id));
        $this->assertSame('rejected', PaymentCancellation::sole()->status);

        // Penyetuju yang mengajukan sendiri langsung dijalankan.
        $this->actingAs($this->owner)->post(route('payments.cancel.store', $second), ['reason' => 'Tercatat dobel'])->assertSessionHas('success');
        $this->assertNull(Payment::find($second->id));
        $billing = $this->billing->fresh();
        $this->assertSame(Billing::STATUS_UNPAID, $billing->status);
        $this->assertSame(50000.0, $billing->outstandingAmount());
        $this->assertSame(1, $billing->payments()->count());
    }

    public function test_only_manual_payments_can_be_cancelled(): void
    {
        $deposit = $this->billing->payments()->create(['amount' => 10000, 'payment_date' => now()->toDateString(), 'payment_method' => Payment::METHOD_DEPOSIT]);
        $online = $this->billing->payments()->create(['amount' => 10000, 'payment_date' => now()->toDateString(), 'payment_method' => 'duitku']);

        $this->actingAs($this->owner);
        foreach ([$deposit, $online] as $payment) {
            $this->get(route('payments.cancel', $payment))->assertOk()->assertSee('tidak bisa dibatalkan');
            $this->post(route('payments.cancel.store', $payment), ['reason' => 'Coba batalkan'])->assertSessionHas('error');
            $this->assertNotNull(Payment::find($payment->id));
        }
        $this->assertSame(0, PaymentCancellation::count());

        // Tanpa izin pembayaran sama sekali: tidak bisa membuka form.
        $operator = User::factory()->withBillingRole(Permissions::OPERATOR)->create();
        $manual = $this->pay(50000);
        $this->actingAs($operator)->get(route('payments.cancel', $manual))->assertForbidden();
    }
}
