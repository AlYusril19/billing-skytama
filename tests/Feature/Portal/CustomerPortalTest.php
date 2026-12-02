<?php

namespace Tests\Feature\Portal;

use App\Http\Middleware\EnsurePortalCustomer;
use App\Models\AuditLog;
use App\Models\CustomerAccount;
use App\Models\CustomerChangeRequest;
use App\Models\NotificationLog;
use App\Models\OnlinePayment;
use App\Services\Payment\PaymentService;
use App\Services\PaymentGateway\OnlinePaymentService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Portal pelanggan: autentikasi, aktivasi, reset password, isolasi data (IDOR),
 * tagihan & invoice, profil.
 */
class CustomerPortalTest extends PortalTestCase
{
    /** Ambil link (token) terakhir dari antrian WhatsApp. */
    private function linkFromWhatsapp(string $type): string
    {
        $message = NotificationLog::where('type', $type)->latest('id')->value('message');
        preg_match('#https?://\S+#', (string) $message, $m);

        return $m[0];
    }

    public function test_login_with_customer_code_or_phone_and_logout(): void
    {
        [$customer] = $this->customerWithBilling(['phone' => '0812-3456-7890']);
        $this->activeAccount($customer);

        $this->get(route('portal.dashboard'))->assertRedirect(route('portal.login'));

        $this->post(route('portal.login.store'), ['identifier' => $customer->customer_code, 'password' => 'salah123'])
            ->assertSessionHasErrors('identifier');
        $this->assertGuest('customer');

        $this->post(route('portal.login.store'), ['identifier' => '6281234567890', 'password' => self::PASSWORD])
            ->assertRedirect(route('portal.dashboard'));
        $this->assertAuthenticated('customer');
        $this->assertGuest('web'); // tidak tercampur dengan sesi admin

        $this->get(route('portal.dashboard'))->assertOk()->assertSee($customer->name)->assertSee('Rp 150.000');

        $this->post(route('portal.logout'))->assertRedirect(route('portal.login'));
        $this->assertGuest('customer');

        $this->assertTrue(AuditLog::where('event', 'portal.login')->where('actor_type', 'customer')->exists());
        $this->assertTrue(AuditLog::where('event', 'portal.login_failed')->exists());
        $this->assertTrue(AuditLog::where('event', 'portal.logout')->exists());
    }

    public function test_login_is_rate_limited_and_disabled_account_cannot_login(): void
    {
        [$customer] = $this->customerWithBilling();
        $account = $this->activeAccount($customer);

        foreach (range(1, 5) as $i) {
            $this->post(route('portal.login.store'), ['identifier' => $customer->customer_code, 'password' => 'salah'.$i]);
        }

        $this->post(route('portal.login.store'), ['identifier' => $customer->customer_code, 'password' => self::PASSWORD])
            ->assertSessionHasErrors('identifier');
        $this->assertStringContainsString('Terlalu banyak', session('errors')->first('identifier'));

        RateLimiter::clear('login:'.sha1('portal|'.strtolower($customer->customer_code).'|127.0.0.1'));
        $account->update(['status' => CustomerAccount::STATUS_DISABLED]);

        $this->post(route('portal.login.store'), ['identifier' => $customer->customer_code, 'password' => self::PASSWORD])
            ->assertSessionHasErrors('identifier');
        $this->assertStringContainsString('dinonaktifkan', session('errors')->first('identifier'));
        $this->assertGuest('customer');
    }

    public function test_admin_session_does_not_grant_portal_access_and_vice_versa(): void
    {
        [$customer] = $this->customerWithBilling();
        $account = $this->activeAccount($customer);

        $this->actingAs($this->admin)->get(route('portal.dashboard'))->assertRedirect(route('portal.login'));

        $this->app['auth']->forgetGuards();
        $this->actingAsCustomer($account)->get(route('billings.index'))->assertRedirect(route('login'));
    }

    public function test_admin_invites_customer_and_customer_activates_with_one_time_link(): void
    {
        $this->enableWhatsapp();
        [$customer] = $this->customerWithBilling();

        $this->actingAs($this->admin)->post(route('portal-admin.invite', $customer))->assertSessionHas('success');

        $account = CustomerAccount::sole();
        $this->assertSame(CustomerAccount::STATUS_INVITED, $account->status);
        $this->assertNull($account->password);
        $link = $this->linkFromWhatsapp('portal_invite');
        $this->assertStringNotContainsString($link, json_encode(AuditLog::where('event', 'portal.invited')->sole()->meta));

        $this->app['auth']->forgetGuards();
        $this->get($link)->assertOk()->assertSee('Buat Password Portal');
        $this->post($link, ['password' => 'pendek', 'password_confirmation' => 'pendek'])->assertSessionHasErrors('password');
        $this->post($link, ['password' => 'baru12345', 'password_confirmation' => 'baru12345'])
            ->assertRedirect(route('portal.dashboard'));

        $this->assertSame(CustomerAccount::STATUS_ACTIVE, $account->fresh()->status);
        $this->assertAuthenticated('customer');

        // Link sekali pakai.
        $this->post(route('portal.logout'));
        $this->get($link)->assertOk()->assertSee('tidak berlaku');
        $this->post($link, ['password' => 'lain12345', 'password_confirmation' => 'lain12345'])->assertSessionHasErrors('password');

        // Undang ulang akun yang sudah aktif ditolak.
        $this->actingAs($this->admin)->post(route('portal-admin.invite', $customer))->assertSessionHas('error');
    }

    public function test_invite_without_whatsapp_shows_link_once_to_admin(): void
    {
        [$customer] = $this->customerWithBilling();

        $this->actingAs($this->admin)->post(route('portal-admin.invite', $customer))
            ->assertSessionHas('portal_link', fn ($url) => str_contains($url, '/portal/aktivasi/'));
        $this->assertSame(0, NotificationLog::count());
    }

    public function test_self_activation_request_requires_matching_data_and_admin_approval(): void
    {
        $this->enableWhatsapp();
        [$customer] = $this->customerWithBilling(['nik' => '3507123456789012', 'phone' => '081234500001']);

        // Data tidak cocok: pesan sama, tidak ada akun.
        $this->post(route('portal.request.store'), ['customer_code' => $customer->customer_code, 'nik' => '3507123456789999', 'phone' => '081234500001'])
            ->assertRedirect(route('portal.login'))->assertSessionHas('status');
        $this->assertSame(0, CustomerAccount::count());

        $this->post(route('portal.request.store'), ['customer_code' => $customer->customer_code, 'nik' => '3507123456789012', 'phone' => '+62 812-3450-0001'])
            ->assertSessionHas('status');
        $account = CustomerAccount::sole();
        $this->assertSame(CustomerAccount::STATUS_REQUESTED, $account->status);
        $this->assertNull($account->password);

        // Belum disetujui: tidak bisa login, tidak ada link.
        $this->assertSame(0, NotificationLog::where('type', 'portal_invite')->count());

        $this->actingAs($this->admin)->get(route('portal-admin.index'))->assertOk()->assertSee($customer->name)->assertSee('Kirim Link');
        $this->post(route('portal-admin.invite', $customer))->assertSessionHas('success');

        $account->refresh();
        $this->assertSame(CustomerAccount::STATUS_INVITED, $account->status);
        $this->assertSame($this->admin->id, $account->approved_by);
        $this->assertSame(1, NotificationLog::where('type', 'portal_invite')->count());
    }

    public function test_admin_can_reject_activation_request(): void
    {
        [$customer] = $this->customerWithBilling(['nik' => '3507123456789012']);
        $this->post(route('portal.request.store'), ['customer_code' => $customer->customer_code, 'nik' => '3507123456789012', 'phone' => $customer->phone]);
        $account = CustomerAccount::sole();

        $this->actingAs($this->admin)->post(route('portal-admin.reject', $account), ['reason' => 'Data tidak sesuai'])->assertSessionHas('success');
        $this->assertSame(0, CustomerAccount::count());
    }

    public function test_forgot_and_reset_password_ends_other_sessions(): void
    {
        $this->enableWhatsapp();
        [$customer] = $this->customerWithBilling();
        $account = $this->activeAccount($customer);
        $this->travel(1)->minutes();

        // Respons sama untuk akun yang tidak ada.
        $this->post(route('portal.password.email'), ['identifier' => 'CUS-TIDAK-ADA'])->assertSessionHas('status');
        $this->assertSame(0, NotificationLog::where('type', 'portal_reset')->count());

        $this->post(route('portal.password.email'), ['identifier' => $customer->customer_code])->assertSessionHas('status');
        $link = $this->linkFromWhatsapp('portal_reset');

        $this->post($link, ['password' => 'gantiBaru1', 'password_confirmation' => 'gantiBaru1'])->assertRedirect(route('portal.login'));

        // Sesi lama (stempel password lama) diakhiri.
        $this->actingAs($account->fresh(), 'customer');
        $this->app['auth']->shouldUse('web');
        $this->withSession([EnsurePortalCustomer::SESSION_PASSWORD_KEY => (string) $account->password_changed_at->timestamp])
            ->get(route('portal.dashboard'))->assertRedirect(route('portal.login'));

        $this->app['auth']->forgetGuards();
        $this->post(route('portal.login.store'), ['identifier' => $customer->customer_code, 'password' => 'gantiBaru1'])
            ->assertRedirect(route('portal.dashboard'));
        $this->assertTrue(AuditLog::where('event', 'portal.password_reset')->exists());
    }

    public function test_change_password_requires_current_password(): void
    {
        [$customer] = $this->customerWithBilling();
        $account = $this->activeAccount($customer);

        $this->actingAsCustomer($account)->put(route('portal.profile.password'), [
            'current_password' => 'salah', 'password' => 'baru12345', 'password_confirmation' => 'baru12345',
        ])->assertSessionHasErrors('current_password');

        $this->put(route('portal.profile.password'), [
            'current_password' => self::PASSWORD, 'password' => 'baru12345', 'password_confirmation' => 'baru12345',
        ])->assertSessionHas('success');

        // Sesi yang mengganti password tetap login.
        $this->get(route('portal.profile'))->assertOk();
        $this->assertTrue(Hash::check('baru12345', $account->fresh()->password));
    }

    public function test_customer_only_sees_own_billings_invoices_and_transactions(): void
    {
        $this->fakeDuitku();
        [$mine, $myBilling] = $this->customerWithBilling();
        [$other, $otherBilling] = $this->customerWithBilling();
        $account = $this->activeAccount($mine);
        $otherOnline = app(OnlinePaymentService::class)->checkoutUrl($otherBilling);

        $this->actingAsCustomer($account);

        $this->get(route('portal.billings.index'))->assertOk()
            ->assertSee($myBilling->invoice_number)->assertDontSee($otherBilling->invoice_number);
        $this->get(route('portal.billings.show', $myBilling->invoice_number))->assertOk();

        // IDOR: data customer lain = 404.
        $this->get(route('portal.billings.show', $otherBilling->invoice_number))->assertNotFound();
        $this->get(route('portal.billings.invoice', $otherBilling->invoice_number))->assertNotFound();
        $this->post(route('portal.billings.pay', $otherBilling->invoice_number))->assertNotFound();
        $this->get(route('portal.transactions.show', $otherOnline->merchant_order_id))->assertNotFound();
        $this->get(route('portal.transactions.status', $otherOnline->merchant_order_id))->assertNotFound();

        $otherRequest = CustomerChangeRequest::create([
            'customer_id' => $other->id, 'old_values' => [], 'new_values' => ['phone' => '0899'], 'status' => 'pending',
        ]);
        $this->post(route('portal.profile.change.cancel', $otherRequest))->assertNotFound();
        $this->assertSame('pending', $otherRequest->fresh()->status);

        $this->get(route('portal.payments'))->assertOk()->assertDontSee($otherOnline->merchant_order_id);
    }

    public function test_billing_filters_invoice_and_payment_history(): void
    {
        [$customer, $billing] = $this->customerWithBilling();
        $account = $this->activeAccount($customer);
        app(PaymentService::class)->record($billing, [
            'amount' => 50000, 'payment_date' => '2026-11-05', 'payment_method' => 'cash', 'reference_number' => 'KAS-001',
        ], $this->admin->id);

        $this->actingAsCustomer($account);

        $this->get(route('portal.billings.index', ['status' => 'unpaid']))->assertOk()->assertSee($billing->invoice_number);
        $this->get(route('portal.billings.index', ['status' => 'paid']))->assertOk()->assertDontSee($billing->invoice_number);
        $this->get(route('portal.billings.index', ['period' => '2026-11']))->assertOk()->assertSee($billing->invoice_number);
        $this->get(route('portal.billings.index', ['period' => '2026-10']))->assertOk()->assertDontSee($billing->invoice_number);
        $this->get(route('portal.billings.index', ['status' => 'hack']))->assertSessionHasErrors('status');

        $this->get(route('portal.billings.show', $billing->invoice_number))->assertOk()
            ->assertSee('Rp 50.000')->assertSee('Rp 100.000')->assertSee('KAS-001')->assertSee('Bayar Online');
        $this->get(route('portal.billings.invoice', $billing->invoice_number))->assertOk()
            ->assertSee($billing->invoice_number)->assertSee('Cetak / Simpan PDF');
        $this->get(route('portal.payments'))->assertOk()->assertSee('KAS-001')->assertSee('sisa tagihan Rp 100.000');
    }

    public function test_customer_cannot_change_billing_amount_or_status(): void
    {
        $this->fakeDuitku();
        [$customer, $billing] = $this->customerWithBilling();
        $account = $this->activeAccount($customer);

        // Nominal / status dari request diabaikan: transaksi selalu sebesar sisa tagihan.
        $this->actingAsCustomer($account)
            ->post(route('portal.billings.pay', $billing->invoice_number), ['amount' => 1000, 'status' => 'paid', 'total_amount' => 1])
            ->assertRedirect();

        $this->assertEquals(150000, OnlinePayment::sole()->amount);
        $this->assertSame('unpaid', $billing->fresh()->status);
        $this->assertEquals(150000, $billing->fresh()->total_amount);

        // Tidak ada route ubah / hapus pembayaran di portal.
        $this->put('/portal/tagihan/'.$billing->invoice_number, ['total_amount' => 1])->assertStatus(405);
    }

    public function test_email_changes_directly_but_phone_needs_admin_approval(): void
    {
        $this->enableWhatsapp();
        [$customer] = $this->customerWithBilling(['phone' => '081200000001']);
        $account = $this->activeAccount($customer);

        $this->actingAsCustomer($account)->put(route('portal.profile.email'), ['email' => 'baru@example.test'])->assertSessionHas('success');
        $this->assertSame('baru@example.test', $customer->fresh()->email);

        $this->post(route('portal.profile.change'), ['phone' => '081299999999', 'address' => 'Jl. Baru 1'])->assertSessionHas('success');
        $this->assertSame('081200000001', $customer->fresh()->phone, 'belum berubah sebelum disetujui');
        $this->post(route('portal.profile.change'), ['phone' => '081288888888'])->assertSessionHasErrors('phone');

        $change = CustomerChangeRequest::sole();
        $this->app['auth']->forgetGuards();
        // Notification Center: tugas approval untuk pemegang portal.manage, status ikut keputusan.
        $task = \App\Models\UserNotification::where('subject_type', $change->getMorphClass())->where('user_id', $this->admin->id)->sole();
        $this->assertSame('pending', $task->approval_status);
        $this->actingAs($this->admin)->post(route('portal-admin.changes.approve', $change))->assertSessionHas('success');
        $this->assertSame('approved', $task->fresh()->approval_status);

        $this->assertSame('081299999999', $customer->fresh()->phone);
        $this->assertSame('Jl. Baru 1', $customer->fresh()->address);
        $this->assertSame('approved', $change->fresh()->status);
        $this->assertTrue(NotificationLog::where('type', 'portal_change_reviewed')->exists());
        $this->assertTrue(AuditLog::where('event', 'portal.change_approved')->exists());
    }

    public function test_archived_customer_session_is_ended(): void
    {
        [$customer] = $this->customerWithBilling();
        $account = $this->activeAccount($customer);
        $customer->delete();

        $this->actingAsCustomer($account)->get(route('portal.dashboard'))->assertRedirect(route('portal.login'));
    }

    public function test_portal_pages_render(): void
    {
        [$customer, $billing] = $this->customerWithBilling();
        $account = $this->activeAccount($customer);

        $this->get(route('portal.login'))->assertOk();
        $this->get(route('portal.request'))->assertOk();
        $this->get(route('portal.password.request'))->assertOk();
        $this->get(route('portal.activate', str_repeat('a', 64)))->assertOk()->assertSee('tidak berlaku');

        $this->actingAsCustomer($account);
        foreach (['portal.dashboard', 'portal.service', 'portal.billings.index', 'portal.payments', 'portal.profile'] as $route) {
            $this->get(route($route))->assertOk();
        }

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin)->get(route('customers.show', $customer))->assertOk()->assertSee('Portal Pelanggan');
        $this->get(route('portal-admin.index'))->assertOk();
    }

    public function test_service_status_change_notifies_customer(): void
    {
        $this->enableWhatsapp();
        [$customer] = $this->customerWithBilling();
        $customer->service->update(['status' => 'suspended']);

        $this->assertStringContainsString('suspend', NotificationLog::where('type', 'service_status')->sole()->message);
    }
}
