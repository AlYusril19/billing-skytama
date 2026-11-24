<?php

namespace Tests\Feature;

use App\Models\Billing;
use App\Models\Configuration;
use App\Models\NotificationLog;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Notification\NotificationService;
use App\Services\Payment\PaymentService;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ConfigurationSeeder::class);
        // Integrasi yang menulis data harus diberi izin eksplisit (Phase 10).
        config(['services.billing_api.key' => 'test-key', 'services.billing_api.permissions' => 'customers.view,customers.create,customers.update,billing-periods.view,billing-periods.manage,billings.view,payments.create,notifications.view,notifications.remind,notifications.manage']);

        $this->user = $this->makeUser();
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function setConfig(array $values): void
    {
        foreach ($values as $key => $value) {
            Configuration::where('key', $key)->update(['value' => $value]);
        }
    }

    private function enableWhatsapp(array $extra = []): void
    {
        $this->setConfig(['notification_whatsapp_enabled' => '1'] + $extra);
    }

    /** Satu customer + layanan + billing periode Nov 2026 (jatuh tempo 10 Nov, Rp 150.000). */
    private function makeBilling(array $customer = []): Billing
    {
        $this->makeService($this->makeCustomer(['name' => 'Andi', 'phone' => '0812-3456-7890'] + $customer), $this->user);
        app(BillingService::class)->generate($this->makePeriod($this->user));

        return Billing::sole();
    }

    /** @param  array  ...$bodies  respons Fonnte berurutan */
    private function fakeFonnte(array ...$bodies): void
    {
        config(['services.whatsapp.driver' => 'fonnte', 'services.whatsapp.fonnte_token' => 'secret-token']);
        app()->forgetInstance(NotificationService::class);

        $sequence = Http::sequence();
        foreach ($bodies ?: [['status' => true, 'id' => ['80001']]] as $body) {
            $sequence->push($body);
        }

        Http::fake(['api.fonnte.com/*' => $sequence]);
    }

    public function test_phone_numbers_are_normalized(): void
    {
        $this->assertSame('6281234567890', NotificationService::normalizePhone('0812-3456-7890'));
        $this->assertSame('6281234567890', NotificationService::normalizePhone('+62 812 3456 7890'));
        $this->assertSame('6281234567890', NotificationService::normalizePhone('81234567890'));
        $this->assertNull(NotificationService::normalizePhone('12345'));
        $this->assertNull(NotificationService::normalizePhone(null));
    }

    public function test_nothing_is_queued_while_notifications_are_disabled(): void
    {
        $billing = $this->makeBilling();

        app(PaymentService::class)->record($billing, ['amount' => 150000, 'payment_date' => today()->toDateString()], $this->user->id);

        $this->assertSame(0, NotificationLog::count());
    }

    public function test_generate_queues_invoice_and_admin_summary(): void
    {
        $this->enableWhatsapp();
        $this->setConfig(['notification_telegram_enabled' => '1', 'telegram_admin_chat_ids' => '111, 222']);

        $billing = $this->makeBilling();

        $invoice = NotificationLog::where('type', 'invoice_issued')->sole();
        $this->assertSame('6281234567890', $invoice->recipient);
        $this->assertSame($billing->id, $invoice->billing_id);
        $this->assertSame(NotificationLog::STATUS_PENDING, $invoice->status);
        $this->assertStringContainsString($billing->invoice_number, $invoice->message);
        $this->assertStringContainsString('Rp 150.000', $invoice->message);
        $this->assertStringContainsString('10 November 2026', $invoice->message);
        $this->assertStringNotContainsString('{', $invoice->message);

        $this->assertEqualsCanonicalizing(
            ['111', '222'],
            NotificationLog::where('type', 'admin_generate')->pluck('recipient')->all()
        );
    }

    public function test_payment_queues_receipt_and_dispatch_sends_through_fonnte(): void
    {
        $billing = $this->makeBilling();
        $this->enableWhatsapp();
        $this->fakeFonnte();

        app(PaymentService::class)->record($billing, ['amount' => 50000, 'payment_date' => '2026-11-05', 'payment_method' => 'cash'], $this->user->id);

        $log = NotificationLog::where('type', 'payment_received')->sole();
        $this->assertStringContainsString('Rp 50.000', $log->message);
        $this->assertStringContainsString('Sisa tagihan: Rp 100.000', $log->message);
        $this->assertStringContainsString('05 November 2026', $log->message);

        $this->artisan('notifications:dispatch')->assertSuccessful();

        $log->refresh();
        $this->assertSame(NotificationLog::STATUS_SENT, $log->status);
        $this->assertSame('fonnte', $log->driver);
        $this->assertSame('80001', $log->provider_message_id);
        $this->assertNotNull($log->sent_at);

        Http::assertSent(fn (HttpRequest $request) => $request->hasHeader('Authorization', 'secret-token')
            && $request['target'] === '6281234567890'
            && $request['message'] === $log->message);
    }

    public function test_failed_send_is_recorded_and_retried_later(): void
    {
        $billing = $this->makeBilling();
        $this->enableWhatsapp();
        $this->fakeFonnte(['status' => false, 'reason' => 'device disconnected'], ['status' => true, 'id' => ['9']]);

        app(PaymentService::class)->record($billing, ['amount' => 150000, 'payment_date' => today()->toDateString()], $this->user->id);
        $notifications = app(NotificationService::class);

        $this->assertSame(['sent' => 0, 'failed' => 1], $notifications->dispatchPending());

        $log = NotificationLog::sole();
        $this->assertSame(NotificationLog::STATUS_FAILED, $log->status);
        $this->assertSame('device disconnected', $log->last_error);
        $this->assertSame(1, $log->attempts);

        // Belum 10 menit: tidak dicoba ulang.
        $this->assertSame(['sent' => 0, 'failed' => 0], $notifications->dispatchPending());

        Carbon::setTestNow(now()->addMinutes(11));

        $this->assertSame(['sent' => 1, 'failed' => 0], $notifications->dispatchPending());
        $this->assertSame(2, $log->fresh()->attempts);
    }

    public function test_failed_message_stops_after_max_attempts(): void
    {
        $log = NotificationLog::create([
            'channel' => 'whatsapp', 'type' => 'test', 'recipient' => '6281234567890', 'message' => 'x',
            'status' => NotificationLog::STATUS_FAILED, 'attempts' => NotificationLog::MAX_ATTEMPTS,
        ]);
        NotificationLog::whereKey($log->id)->update(['updated_at' => now()->subHour()]);

        $this->assertSame(['sent' => 0, 'failed' => 0], app(NotificationService::class)->dispatchPending());
    }

    public function test_reminders_follow_configured_days_and_are_not_duplicated(): void
    {
        $this->enableWhatsapp(['notify_due_reminder_days' => '3', 'notify_overdue_days' => '1,7', 'notify_invoice_issued' => '0']);
        $billing = $this->makeBilling(); // jatuh tempo 2026-11-10

        $this->artisan('notifications:send-reminders', ['--date' => '2026-11-07'])->assertSuccessful();
        $this->artisan('notifications:send-reminders', ['--date' => '2026-11-07'])->assertSuccessful();
        $this->assertSame(1, NotificationLog::where('type', 'due_reminder')->count());

        $this->artisan('notifications:send-reminders', ['--date' => '2026-11-09'])->assertSuccessful();
        $this->assertSame(1, NotificationLog::count());

        $this->artisan('notifications:send-reminders', ['--date' => '2026-11-11'])->assertSuccessful();
        $this->artisan('notifications:send-reminders', ['--date' => '2026-11-17'])->assertSuccessful();

        $overdue = NotificationLog::where('type', 'overdue_reminder')->orderBy('id')->get();
        $this->assertCount(2, $overdue);
        $this->assertStringContainsString('lewat jatuh tempo 1 hari', $overdue[0]->message);
        $this->assertStringContainsString('lewat jatuh tempo 7 hari', $overdue[1]->message);

        // Setelah lunas tidak ada pengingat lagi.
        $billing->update(['status' => Billing::STATUS_PAID]);
        $this->setConfig(['notify_overdue_days' => '1,7,14']);
        $this->artisan('notifications:send-reminders', ['--date' => '2026-11-24'])->assertSuccessful();
        $this->assertSame(3, NotificationLog::count());
    }

    public function test_archived_customer_gets_no_reminder(): void
    {
        $this->enableWhatsapp(['notify_invoice_issued' => '0']);
        $billing = $this->makeBilling();
        $billing->customer->delete();

        $this->artisan('notifications:send-reminders', ['--date' => '2026-11-07'])->assertSuccessful();

        $this->assertSame(0, NotificationLog::count());
    }

    public function test_manual_reminder_from_billing_page(): void
    {
        $billing = $this->makeBilling();

        $this->post(route('billings.remind', $billing))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame(0, NotificationLog::count());

        $this->enableWhatsapp(['notify_invoice_issued' => '0']);

        $this->get(route('billings.show', $billing))->assertOk()->assertSee('Kirim Pengingat');

        $this->post(route('billings.remind', $billing))->assertSessionHas('success');

        $log = NotificationLog::sole();
        $this->assertSame('manual_reminder', $log->type);
        $this->assertSame(NotificationLog::STATUS_SENT, $log->status); // driver log
        $this->assertSame('log', $log->driver);
        $this->assertSame($this->user->id, $log->created_by);

        $this->get(route('billings.show', $billing))->assertSee('Pengingat manual');
    }

    public function test_notification_page_resend_and_test_message(): void
    {
        $this->get(route('notifications.index'))->assertOk()->assertSee('Mode uji');

        $log = NotificationLog::create([
            'channel' => 'whatsapp', 'type' => 'test', 'recipient' => '6281234567890',
            'recipient_name' => 'Andi', 'message' => 'Halo Andi', 'status' => 'failed', 'attempts' => 1,
        ]);

        $this->get(route('notifications.index', ['status' => 'failed']))->assertOk()->assertSee('Halo Andi')->assertSee('Kirim Ulang');

        $this->post(route('notifications.resend', $log))->assertSessionHas('success');
        $this->assertSame('sent', $log->fresh()->status);

        $this->post(route('notifications.resend', $log))->assertSessionHas('warning');

        $this->post(route('notifications.test'), ['channel' => 'whatsapp', 'recipient' => '123', 'message' => 'tes'])
            ->assertSessionHasErrors('recipient');

        $this->post(route('notifications.test'), ['channel' => 'whatsapp', 'recipient' => '081234567890', 'message' => 'tes'])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('notification_logs', ['type' => 'test', 'recipient' => '6281234567890', 'status' => 'sent']);
    }

    public function test_notification_settings_can_be_saved(): void
    {
        $this->put(route('configurations.update'), ['configurations' => [
            'notification_whatsapp_enabled' => '1',
            'notify_due_reminder_days' => '3, 1',
            'template_due_reminder' => 'Halo {nama}, tagihan {invoice}',
        ]])->assertSessionHasNoErrors();

        $this->assertSame('3, 1', Configuration::where('key', 'notify_due_reminder_days')->value('value'));

        $this->put(route('configurations.update'), ['configurations' => [
            'notify_overdue_days' => 'besok',
            'telegram_admin_chat_ids' => 'abc',
        ]])->assertSessionHasErrors(['configurations.notify_overdue_days', 'configurations.telegram_admin_chat_ids']);

        $this->get(route('configurations.index'))->assertOk()->assertSee('Notifikasi')->assertSee('{jatuh_tempo}');
    }

    public function test_api_lists_resends_and_reminds(): void
    {
        $headers = ['X-API-Key' => 'test-key'];
        $billing = $this->makeBilling();
        $this->enableWhatsapp();

        $this->postJson("/api/v1/billings/{$billing->invoice_number}/remind", [], $headers)
            ->assertCreated()
            ->assertJsonPath('data.type', 'manual_reminder')
            ->assertJsonPath('data.status', 'sent');

        $log = NotificationLog::sole();

        $this->getJson('/api/v1/notifications?status=sent', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.id', $log->id)
            ->assertJsonPath('data.0.invoice_number', $billing->invoice_number)
            ->assertJsonPath('meta.status_counts.sent', 1);

        $this->postJson("/api/v1/notifications/{$log->id}/resend", [], $headers)->assertStatus(409);

        $this->getJson('/api/v1/notifications?status=unknown', $headers)->assertStatus(422);
    }
}
