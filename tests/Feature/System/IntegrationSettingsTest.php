<?php

namespace Tests\Feature\System;

use App\Models\AuditLog;
use App\Models\IntegrationSetting;
use App\Models\User;
use App\Services\Integration\IntegrationSettingsService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class IntegrationSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function settings(): IntegrationSettingsService
    {
        return app(IntegrationSettingsService::class);
    }

    public function test_secret_is_encrypted_in_db_applied_to_config_and_not_audited(): void
    {
        $admin = User::factory()->create(); // superadmin

        $this->actingAs($admin)->put(route('system.integrations.update', 'telegram'), [
            'driver' => 'telegram',
            'bot_token' => '123456:RAHASIA-bot-token',
        ])->assertRedirect(route('system.integrations.index'));

        $row = IntegrationSetting::where(['service' => 'telegram', 'key' => 'bot_token'])->firstOrFail();
        $this->assertTrue($row->is_secret);
        $this->assertStringNotContainsString('RAHASIA', $row->getRawOriginal('value'));
        $this->assertSame('123456:RAHASIA-bot-token', Crypt::decryptString($row->getRawOriginal('value')));

        $this->assertSame('telegram', config('services.telegram.driver'));
        $this->assertSame('123456:RAHASIA-bot-token', config('services.telegram.bot_token'));

        $log = AuditLog::where('event', 'integration.updated')->firstOrFail();
        $this->assertStringNotContainsString('RAHASIA', json_encode([$log->old_values, $log->new_values, $log->meta]));

        // Halaman tidak pernah menampilkan rahasia utuh.
        $this->actingAs($admin)->get(route('system.integrations.index'))
            ->assertOk()
            ->assertDontSee('RAHASIA-bot-token')
            ->assertSee('Tersimpan di web');

        // Rahasia kosong = tidak diubah.
        $this->actingAs($admin)->put(route('system.integrations.update', 'telegram'), ['driver' => 'telegram', 'bot_token' => '']);
        $this->assertSame('123456:RAHASIA-bot-token', config('services.telegram.bot_token'));
    }

    public function test_empty_value_falls_back_to_env_and_new_instances_apply_stored_values(): void
    {
        $envUrl = config('services.whatsapp.fonnte_url');
        $settings = $this->settings();

        $settings->save('whatsapp', ['fonnte_url' => 'https://wa.contoh.test/send', 'fonnte_token' => 'tok-web']);
        $this->assertSame('https://wa.contoh.test/send', config('services.whatsapp.fonnte_url'));

        // Request / proses baru (config dari .env) ikut memakai nilai web.
        config(['services.whatsapp.fonnte_url' => $envUrl, 'services.whatsapp.fonnte_token' => null]);
        app()->forgetInstance(IntegrationSettingsService::class);
        $this->settings()->applyToConfig();
        $this->assertSame('https://wa.contoh.test/send', config('services.whatsapp.fonnte_url'));
        $this->assertSame('tok-web', config('services.whatsapp.fonnte_token'));

        // Dikosongkan → kembali ke .env; rahasia dihapus dengan clear[].
        $this->settings()->save('whatsapp', ['fonnte_url' => '', 'clear' => ['fonnte_token' => '1']]);
        $this->assertSame($envUrl, config('services.whatsapp.fonnte_url'));
        $this->assertNull(config('services.whatsapp.fonnte_token'));
        $this->assertSame(0, IntegrationSetting::where('service', 'whatsapp')->count());
    }

    public function test_missing_table_is_safe(): void
    {
        Schema::drop('integration_settings');
        $this->settings()->flushCache();
        app()->forgetInstance(IntegrationSettingsService::class);

        $this->settings()->applyToConfig(); // tidak melempar exception
        $this->assertIsArray($this->settings()->overview());
    }

    public function test_gudang_is_not_configurable_from_web_and_stays_on_env(): void
    {
        $admin = User::factory()->create();
        $envUrl = config('services.gudang.url');

        $this->actingAs($admin)->put('/sistem/koneksi-api/gudang', ['url' => 'http://gudang-palsu.test'])->assertNotFound();
        $this->actingAs($admin)->get(route('system.integrations.index'))->assertOk()->assertDontSee('URL API Gudang');
        $this->expectException(\DomainException::class);

        try {
            $this->settings()->save('gudang', ['url' => 'http://gudang-palsu.test']);
        } finally {
            $this->assertSame($envUrl, config('services.gudang.url'));
            $this->assertSame(0, IntegrationSetting::count());
        }
    }

    public function test_connection_test_button_reports_result_without_saving(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['username' => 'skytama_bot']])]);

        $this->actingAs(User::factory()->create())
            ->post(route('system.integrations.test', 'telegram'), ['driver' => 'telegram', 'bot_token' => 'tok-uji'])
            ->assertSessionHas('integration_test.telegram.ok', true);

        $this->assertSame(0, IntegrationSetting::count());
    }

    public function test_only_superadmin_can_manage_connections(): void
    {
        $operator = User::factory()->withBillingRole('admin')->create();

        $this->actingAs($operator)->get(route('system.integrations.index'))->assertForbidden();
        $this->actingAs($operator)->put(route('system.integrations.update', 'telegram'), ['driver' => 'telegram'])->assertForbidden();
        $this->actingAs($operator)->get(route('system.api-clients.index'))->assertForbidden();
    }

    public function test_artisan_reset_returns_connection_to_env(): void
    {
        $envDriver = config('services.telegram.driver');
        $this->settings()->save('telegram', ['driver' => 'telegram', 'bot_token' => 'x']);

        $this->artisan('integrations:reset', ['service' => 'telegram', '--force' => true])->assertSuccessful();

        $this->assertSame(0, IntegrationSetting::count());
        $this->assertSame($envDriver, config('services.telegram.driver'));
    }

    public function test_api_lists_connections_without_secrets_for_superadmin_only(): void
    {
        $this->settings()->save('duitku', ['api_key' => 'DUITKU-SANGAT-RAHASIA', 'merchant_code' => 'D123']);
        $admin = User::factory()->create();
        config(['services.gudang.url' => 'http://gudang.test', 'services.billing_api.key' => 'env-key']);
        Http::fake(['http://gudang.test/api/auth/me' => Http::response(['data' => ['id' => $admin->master_user_id, 'status' => 'aktif', 'role' => 'superadmin']])]);

        $this->getJson('/api/v1/system/integrations', ['Authorization' => 'Bearer t-1'])
            ->assertOk()
            ->assertJsonFragment(['web_value' => 'D123'])
            ->assertDontSee('DUITKU-SANGAT-RAHASIA');

        $this->getJson('/api/v1/system/integrations', ['X-API-Key' => 'env-key'])->assertForbidden();
    }
}
