<?php

namespace Tests\Feature\Finance;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** Konfigurasi → Aplikasi Kolektif: APK di bawah versi minimum ditolak 426 & APK terbaru bisa diunduh. */
class KolektifAppVersionTest extends FinanceTestCase
{
    private User $admin;

    private User $kasir;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->withBillingRole(Permissions::ADMIN)->create(['name' => 'Admin Rina']);
        $this->kasir = User::factory()->withBillingRole(Permissions::CASHIER)->create();
        config(['services.gudang.url' => 'http://gudang.test']);
        Http::fake(['http://gudang.test/api/auth/me' => Http::response(['data' => [
            'id' => $this->kasir->master_user_id, 'status' => 'aktif', 'role' => $this->kasir->role,
        ]])]);
    }

    private function apk(string $name = 'app-release.apk'): UploadedFile
    {
        $file = tempnam(sys_get_temp_dir(), 'apk');
        $zip = new \ZipArchive;
        $zip->open($file, \ZipArchive::OVERWRITE);
        $zip->addFromString('AndroidManifest.xml', 'manifest');
        $zip->addFromString('classes.dex', 'dex');
        $zip->close();

        return new UploadedFile($file, $name, 'application/vnd.android.package-archive', null, true);
    }

    private function configure(array $form): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin)->put(route('configurations.kolektif-app.update'), $form);
    }

    /** Request seperti dari APK: origin WebView Capacitor + (opsional) header versi. */
    private function fromApk(?string $version)
    {
        $headers = ['Origin' => 'http://localhost', 'Authorization' => 'Bearer tok-kasir'];
        if ($version) {
            $headers['X-Kolektif-Version'] = $version;
        }

        return $this->withHeaders($headers);
    }

    public function test_only_configuration_managers_can_manage_the_app(): void
    {
        $this->actingAs($this->admin)->get(route('configurations.kolektif-app'))->assertOk()->assertSee('Aplikasi Kolektif (APK)');
        $this->actingAs($this->kasir)->get(route('configurations.kolektif-app'))->assertForbidden();
        $this->actingAs($this->kasir)->put(route('configurations.kolektif-app.update'), ['min_version' => '1.5.1'])->assertForbidden();
    }

    public function test_without_minimum_every_app_version_is_allowed(): void
    {
        $this->fromApk(null)->getJson('/api/v1/mobile/profile')->assertOk()
            ->assertJsonPath('data.app.min_version', null);
    }

    public function test_old_and_outdated_apps_are_rejected_with_426_and_download_link(): void
    {
        $this->configure(['apk' => $this->apk(), 'latest_version' => '1.5.1', 'min_version' => '1.5.1', 'release_notes' => 'Perbaikan PIN'])
            ->assertRedirect(route('configurations.kolektif-app'))->assertSessionHasNoErrors();

        // APK lama (tanpa header versi) & versi di bawah minimum.
        $this->fromApk(null)->getJson('/api/v1/mobile/profile')->assertStatus(426)
            ->assertJsonPath('code', 'app_update_required')
            ->assertJsonPath('min_version', '1.5.1')
            ->assertJsonPath('download_url', route('kolektif.download'));
        $this->fromApk('1.5.0')->getJson('/api/v1/cashier/customers?q=ab')->assertStatus(426)
            ->assertJsonPath('current_version', '1.5.0');
        // Login APK lama juga ditolak (pesan memuat link unduhan).
        $login = $this->flushHeaders()->withHeaders(['Origin' => 'http://localhost'])
            ->postJson('/api/v1/auth/login', ['email' => 'a@b.c', 'password' => 'x'])->assertStatus(426);
        $this->assertStringContainsString(route('kolektif.download'), $login->json('message'));
        // Layanan latar Android APK lama (HttpURLConnection, tanpa Origin).
        $this->flushHeaders()->withHeaders(['User-Agent' => 'Dalvik/2.1.0 (Linux; U; Android 13)', 'Authorization' => 'Bearer tok-kasir'])
            ->getJson('/api/v1/mobile/notifications')->assertStatus(426);

        // Versi minimum ke atas lolos, dan profil memberi tahu versi terbaru.
        $this->flushHeaders();
        $this->fromApk('1.5.1')->getJson('/api/v1/mobile/profile')->assertOk()
            ->assertJsonPath('data.app.latest_version', '1.5.1')
            ->assertJsonPath('data.app.release_notes', 'Perbaikan PIN');
        $this->flushHeaders();
        $this->fromApk('1.10.0')->getJson('/api/v1/mobile/profile')->assertOk();

        // Web Billing & klien API lain (bukan APK) tidak terpengaruh.
        $this->flushHeaders()->withToken('tok-kasir')->getJson('/api/v1/mobile/profile')->assertOk();
        $this->assertTrue(AuditLog::where('event', 'configuration.kolektif_app_updated')->exists());
    }

    public function test_latest_apk_can_be_downloaded_without_login(): void
    {
        $this->get(route('kolektif.download'))->assertNotFound();

        $this->configure(['apk' => $this->apk(), 'latest_version' => '1.5.1']);
        $first = json_decode((string) \App\Models\Configuration::where('key', 'kolektif_app')->value('value'), true)['apk_path'];

        $res = $this->get(route('kolektif.download'))->assertOk();
        $this->assertSame('application/vnd.android.package-archive', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('skytama-kolektif-1.5.1.apk', $res->headers->get('Content-Disposition'));

        // Unggah versi baru mengganti file lama.
        $this->travel(2)->seconds();
        $this->configure(['apk' => $this->apk(), 'latest_version' => '1.6.0']);
        Storage::disk('local')->assertMissing($first);
        $this->assertStringContainsString('skytama-kolektif-1.6.0.apk', $this->get(route('kolektif.download'))->headers->get('Content-Disposition'));
    }

    public function test_invalid_uploads_and_unreachable_minimum_are_rejected(): void
    {
        $fake = UploadedFile::fake()->create('virus.apk', 10, 'application/octet-stream');
        $this->configure(['apk' => $fake, 'latest_version' => '1.5.1'])->assertSessionHasErrors('apk');
        $this->configure(['apk' => $this->apk(), 'latest_version' => ''])->assertSessionHasErrors('latest_version');
        $this->configure(['min_version' => '1.5'])->assertSessionHasErrors('min_version');

        // Versi minimum melebihi APK yang tersedia → semua petugas terkunci tanpa jalan keluar.
        $this->configure(['apk' => $this->apk(), 'latest_version' => '1.5.1'])->assertSessionHasNoErrors();
        $this->configure(['min_version' => '1.6.0'])->assertSessionHasErrors('min_version');
    }
}
