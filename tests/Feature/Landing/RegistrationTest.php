<?php

namespace Tests\Feature\Landing;

use App\Services\Configuration\ConfigurationService;
use App\Services\Notification\Channels\ChannelDriver;
use App\Services\Notification\Channels\SendResult;
use App\Services\Notification\NotificationService;
use Landing\Models\PackageDisplay;
use Landing\Support\LandingSettings;

/**
 * Phase 13 — form daftar pasang baru: data TIDAK disimpan; gateway WA bila
 * aktif, fallback chat wa.me ke Admin bila gateway nonaktif / gagal.
 */
class RegistrationTest extends LandingTestCase
{
    private FakeWhatsApp $wa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->package(30, 220000);
        app(LandingSettings::class)->update(['whatsapp_admin' => '0857-5555-6574']);
        $this->wa = new FakeWhatsApp;
        app(NotificationService::class)->useDriver('whatsapp', $this->wa);
    }

    private function form(array $override = []): array
    {
        return array_merge([
            'name' => 'Budi Santoso',
            'whatsapp' => '081234567890',
            'address' => 'Dusun Kalikatir RT 01',
            'package_slug' => PackageDisplay::first()->slug,
            'location' => 'Dekat masjid',
            'notes' => 'Hubungi sore',
        ], $override);
    }

    private function enableGateway(): void
    {
        app(ConfigurationService::class)->set('notification_whatsapp_enabled', '1', 'notification', 'boolean');
    }

    public function test_gateway_off_redirects_visitor_to_admin_whatsapp_with_formatted_message(): void
    {
        $response = $this->post('/site/daftar', $this->form())->assertRedirect('/site/daftar/terima-kasih');
        $result = session('landing_registration');

        $this->assertSame('whatsapp_link', $result['channel']);
        $this->assertStringStartsWith('https://wa.me/6285755556574?text=', $result['whatsapp_url']);
        $message = rawurldecode(substr($result['whatsapp_url'], strpos($result['whatsapp_url'], '=') + 1));
        $this->assertStringContainsString('Halo Admin SKYTAMA, saya ingin mendaftar layanan internet.', $message);
        $this->assertStringContainsString("Nama: Budi Santoso\nNomor WhatsApp: 081234567890\nAlamat pemasangan: Dusun Kalikatir RT 01\nPaket internet: Paket 30 Mbps — Rp220.000/bulan\nLokasi: Dekat masjid\nCatatan: Hubungi sore", $message);
        $this->assertSame([], $this->wa->sent);

        $this->followRedirects($response)->assertSee('Kirim via WhatsApp')->assertSee('data-auto-open', false);
    }

    public function test_input_cannot_inject_lines_or_url_parameters(): void
    {
        $this->post('/site/daftar', $this->form(['name' => "Budi\nPaket internet: GRATIS&phone=1", 'address' => "Jl. A\r\nCatatan: palsu"]));
        $url = session('landing_registration')['whatsapp_url'];

        $this->assertSame(1, substr_count($url, '?'));
        $this->assertStringNotContainsString('&phone=', $url);
        $message = rawurldecode(substr($url, strpos($url, '=') + 1));
        $this->assertStringContainsString('Nama: Budi Paket internet: GRATIS&phone=1', $message);
        $this->assertSame(1, substr_count($message, "\nPaket internet:"));
        $this->assertSame(1, substr_count($message, "\nCatatan:"));
    }

    public function test_gateway_on_sends_to_admin_and_visitor(): void
    {
        $this->enableGateway();
        config(['services.whatsapp.driver' => 'fonnte']);

        $this->post('/site/daftar', $this->form())->assertRedirect('/site/daftar/terima-kasih');

        $this->assertSame('gateway', session('landing_registration')['channel']);
        $this->assertSame(['6285755556574', '6281234567890'], array_column($this->wa->sent, 0));
        $this->assertStringContainsString('Nama: Budi Santoso', $this->wa->sent[0][1]);
        $this->assertStringContainsString('Terima kasih telah mendaftar', $this->wa->sent[1][1]);
    }

    public function test_gateway_failure_falls_back_to_whatsapp_link(): void
    {
        $this->enableGateway();
        $this->wa->fail = true;

        $this->post('/site/daftar', $this->form());

        $result = session('landing_registration');
        $this->assertSame('whatsapp_link', $result['channel']);
        $this->assertStringStartsWith('https://wa.me/6285755556574', $result['whatsapp_url']);
    }

    public function test_gateway_can_be_disabled_from_landing_settings(): void
    {
        $this->enableGateway();
        app(LandingSettings::class)->update(['use_whatsapp_gateway' => false]);

        $this->post('/site/daftar', $this->form());

        $this->assertSame('whatsapp_link', session('landing_registration')['channel']);
        $this->assertSame([], $this->wa->sent);
    }

    public function test_validation_honeypot_and_unavailable_package(): void
    {
        $this->from('/site/daftar')->post('/site/daftar', $this->form(['whatsapp' => '123', 'name' => '']))
            ->assertRedirect('/site/daftar')->assertSessionHasErrors(['whatsapp', 'name']);

        $this->post('/site/daftar', $this->form(['website' => 'http://spam']))->assertSessionHasErrors('website');

        PackageDisplay::first()->update(['status' => 'archived']);
        $this->post('/site/daftar', $this->form())->assertSessionHasErrors('package_slug');
    }

    public function test_registration_is_rate_limited_per_ip(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->post('/site/daftar', $this->form())->assertRedirect();
        }
        $this->post('/site/daftar', $this->form())->assertStatus(429);
    }

    public function test_registration_api_returns_channel_and_link(): void
    {
        $this->postJson('/api/v1/landing/public/registrations', $this->form())
            ->assertCreated()
            ->assertJsonPath('data.channel', 'whatsapp_link')
            ->assertJsonPath('data.package', 'Paket 30 Mbps — Rp220.000/bulan');
    }

    public function test_thanks_page_without_submission_redirects_to_form(): void
    {
        $this->get('/site/daftar/terima-kasih')->assertRedirect('/site/daftar');
    }
}

/** Driver WA palsu: mencatat pesan, bisa diset gagal. */
class FakeWhatsApp implements ChannelDriver
{
    public array $sent = [];

    public bool $fail = false;

    public function name(): string
    {
        return 'fonnte';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function send(string $recipient, string $message): SendResult
    {
        if ($this->fail) {
            return SendResult::failure('gateway down');
        }
        $this->sent[] = [$recipient, $message];

        return SendResult::success('id-'.count($this->sent));
    }
}
