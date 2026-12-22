<?php

namespace Tests\Feature\Network;

use App\Models\AuditLog;
use App\Services\Network\NetworkSyncService;
use App\Services\Network\PppoeMatchSuggester;
use Illuminate\Routing\Middleware\ThrottleRequests;

class PppoeMatchSuggestionTest extends NetworkTestCase
{
    private function score(string $name, string $secret, ?string $alias = null, array $codes = []): int
    {
        $names = array_values(array_filter([PppoeMatchSuggester::normalize($name), $alias ? PppoeMatchSuggester::normalize($alias) : null]));

        return app(PppoeMatchSuggester::class)->score(
            ['names' => $names, 'codes' => $codes],
            ['key' => PppoeMatchSuggester::normalize($secret)]
        )[0];
    }

    public function test_skor_kemiripan_nama_tidak_harus_sama_persis(): void
    {
        // Mirip: tanda baca, angka, urutan kata, salah ketik, sapaan, singkatan.
        $this->assertGreaterThanOrEqual(85, $this->score('Budi Santoso', 'budi.santoso'));
        $this->assertGreaterThanOrEqual(85, $this->score('Budi Santoso', 'budisantoso2'));
        $this->assertGreaterThanOrEqual(85, $this->score('Budi Santoso', 'santoso_budi'));
        $this->assertGreaterThanOrEqual(85, $this->score('Siti Aminah', 'bu-siti-aminah'));
        $this->assertGreaterThanOrEqual(70, $this->score('Muhammad Rizki', 'm.rizky'));
        $this->assertGreaterThanOrEqual(70, $this->score('Slamet Riyadi', 'slametriadi'));
        $this->assertGreaterThanOrEqual(85, $this->score('Ahmad Fauzan', 'tokobarokah', 'Toko Barokah'), 'alias pelanggan ikut dicocokkan');
        $this->assertGreaterThanOrEqual(85, $this->score('Warung Bu Tini', 'tini-warung', 'Bu Tini'));
        $this->assertSame(100, $this->score('Siapa Saja', 'cus900123-dlimas', null, ['cus900123']));

        // Tidak mirip / hanya mirip sebagian: skor rendah.
        $this->assertLessThan(55, $this->score('Budi Santoso', 'ahmad.fauzi'));
        $this->assertLessThan(85, $this->score('Budi Santoso', 'budi'), 'hanya nama depan tidak boleh dianggap yakin');
        $this->assertLessThan(85, $this->score('Budi Santoso', 'budi.hartono'));
    }

    public function test_halaman_saran_mencentang_yang_yakin_lalu_memetakan_sekaligus(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $router = $this->makeRouter();
        $budi = $this->makeService($this->makeCustomer(['name' => 'Budi Santoso']), $this->user);
        $siti = $this->makeService($this->makeCustomer(['name' => 'Siti Aminah']), $this->user);
        $rizki = $this->makeService($this->makeCustomer(['name' => 'Muhammad Rizki']), $this->user);
        $nomatch = $this->makeService($this->makeCustomer(['name' => 'Zulkarnain Effendi']), $this->user);

        $this->fake->addSecret($router, 'budi.santoso-dlm', '20M');
        $this->fake->addSecret($router, 'bu_siti_aminah', '10M');
        $this->fake->addSecret($router, 'm.rizky', '10M');
        $this->fake->addSecret($router, 'kantor-desa', '10M');
        app(NetworkSyncService::class)->sync($router);

        $result = app(PppoeMatchSuggester::class)->suggest();
        $byService = collect($result['suggestions'])->keyBy(fn ($row) => $row['service']->id);
        $this->assertSame('budi.santoso-dlm', $byService[$budi->id]['secret']['name']);
        $this->assertSame('bu_siti_aminah', $byService[$siti->id]['secret']['name']);
        $this->assertSame('m.rizky', $byService[$rizki->id]['secret']['name']);
        $this->assertFalse($byService->has($nomatch->id));

        $this->get(route('network.mappings.index'))->assertOk()->assertSee('Saran pasangan otomatis');
        $this->get(route('network.mappings.suggestions'))->assertOk()
            ->assertSee('budi.santoso-dlm')->assertSee('Budi Santoso')
            ->assertSee('name="pairs['.$budi->id.'][apply]" value="1" data-pair-check', false)
            ->assertDontSee(self::ROUTER_PASSWORD);

        // Admin mencentang Budi & Siti, Rizki tidak dicentang.
        $this->post(route('network.mappings.suggestions.store'), ['pairs' => [
            $budi->id => ['apply' => '1', 'choice' => $router->id.'|budi.santoso-dlm', 'score' => 92],
            $siti->id => ['apply' => '1', 'choice' => $router->id.'|bu_siti_aminah', 'score' => 90],
            $rizki->id => ['choice' => $router->id.'|m.rizky', 'score' => 75],
        ]])->assertRedirect(route('network.mappings.suggestions'))->assertSessionHas('success', '2 layanan berhasil dipetakan.');

        $this->assertSame('budi.santoso-dlm', $budi->fresh()->connection->pppoe_username);
        $this->assertSame('bu_siti_aminah', $siti->fresh()->connection->pppoe_username);
        $this->assertStringContainsString('saran pasangan', $budi->fresh()->connection->notes);
        $this->assertFalse($rizki->fresh()->isNetworkMapped());
        $this->assertTrue(AuditLog::where('event', 'network.mapped')->exists());

        // Secret yang sudah dipakai tidak disarankan lagi; secret yang tidak ada di router ditolak.
        $this->get(route('network.mappings.suggestions'))->assertOk()->assertDontSee('budi.santoso-dlm');
        $this->post(route('network.mappings.suggestions.store'), ['pairs' => [
            $rizki->id => ['apply' => '1', 'choice' => $router->id.'|tidak-ada'],
        ]])->assertSessionHas('error', fn ($m) => str_contains($m, '1 pasangan gagal'));
        $this->assertFalse($rizki->fresh()->isNetworkMapped());

        $this->post(route('network.mappings.suggestions.store'), ['pairs' => [
            $rizki->id => ['choice' => $router->id.'|m.rizky'],
        ]])->assertSessionHas('error', 'Belum ada pasangan yang dicentang.');
    }

    public function test_simpan_dan_petakan_berikutnya_membuka_layanan_berikutnya_pada_filter(): void
    {
        $router = $this->makeRouter();
        $first = $this->makeService($this->makeCustomer(['name' => 'Next Satu']), $this->user);
        $second = $this->makeService($this->makeCustomer(['name' => 'Next Dua']), $this->user);
        $this->fake->addSecret($router, 'next-1');
        $this->fake->addSecret($router, 'next-2');
        $back = ['state' => 'unmapped', 'search' => 'Next'];

        $this->get(route('network.mappings.edit', ['service' => $first] + $back))->assertOk()->assertSee('Simpan &amp; petakan berikutnya', false);
        $this->put(route('network.mappings.update', $first), [
            'network_router_id' => $router->id, 'pppoe_username' => 'next-1', 'back' => $back, 'next' => '1',
        ])->assertRedirect(route('network.mappings.edit', ['service' => $second] + $back));

        $this->put(route('network.mappings.update', $second), [
            'network_router_id' => $router->id, 'pppoe_username' => 'next-2', 'back' => $back, 'next' => '1',
        ])->assertRedirect(route('network.mappings.index', $back))
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Tidak ada lagi layanan'));
    }

    public function test_secret_yang_dilepas_karena_salah_petakan_muncul_lagi_tanpa_sync_ulang(): void
    {
        $router = $this->makeRouter();
        $sync = app(NetworkSyncService::class);
        $budi = $this->makeService($this->makeCustomer(['name' => 'Budi Santoso']), $this->user);
        $siti = $this->makeService($this->makeCustomer(['name' => 'Siti Aminah']), $this->user);
        $this->fake->addSecret($router, 'budi-santoso', '20M');
        $this->fake->addSecret($router, 'siti-aminah', '10M');
        $this->fake->addSecret($router, 'gone-secret', '10M');

        // Salah petakan: Budi dipasang ke secret Siti, lalu router disinkronkan.
        $this->put(route('network.mappings.update', $budi), ['network_router_id' => $router->id, 'pppoe_username' => 'siti-aminah']);
        $sync->sync($router);
        $names = fn () => array_column($sync->unmatchedSecrets($router), 'name');
        $this->assertNotContains('siti-aminah', $names());

        // Diperbaiki: Budi dipindah ke secretnya sendiri → secret Siti langsung bisa dipilih lagi.
        $this->put(route('network.mappings.update', $budi), ['network_router_id' => $router->id, 'pppoe_username' => 'budi-santoso'])
            ->assertSessionHasNoErrors();
        $this->assertContains('siti-aminah', $names());
        $this->assertNotContains('budi-santoso', $names());
        $this->get(route('network.mappings.edit', $siti))->assertOk()->assertSee('siti-aminah');

        // Hapus pemetaan juga mengembalikan secret ke daftar.
        $this->delete(route('network.mappings.destroy', $budi));
        $this->assertContains('budi-santoso', $names());

        // Secret yang menurut snapshot sudah hilang dari router tidak dikembalikan.
        $this->put(route('network.mappings.update', $siti), ['network_router_id' => $router->id, 'pppoe_username' => 'gone-secret']);
        $sync->sync($router);
        $siti->fresh()->connection->forceFill(['secret_exists' => false])->saveQuietly();
        $this->delete(route('network.mappings.destroy', $siti));
        $this->assertNotContains('gone-secret', $names());
    }

    public function test_api_saran_pasangan_dan_konfirmasi(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $router = $this->makeRouter();
        $budi = $this->makeService($this->makeCustomer(['name' => 'Budi Santoso']), $this->user);
        $this->fake->addSecret($router, 'budisantoso2', '20M');
        app(NetworkSyncService::class)->sync($router);

        $this->withApiKey('network.view')->getJson(route('api.v1.network.mapping-suggestions.index'))->assertForbidden();

        $api = $this->withApiKey('network.view,network.mapping');
        $api->getJson(route('api.v1.network.mapping-suggestions.index'))->assertOk()
            ->assertJsonPath('data.0.service.id', $budi->id)
            ->assertJsonPath('data.0.secret.name', 'budisantoso2')
            ->assertJsonPath('data.0.router.id', $router->id)
            ->assertJsonPath('data.0.preselected', true)
            ->assertJsonPath('meta.high_score', PppoeMatchSuggester::HIGH_SCORE)
            ->assertJsonMissingPath('data.0.router.password');

        $api->postJson(route('api.v1.network.mapping-suggestions.store'), ['pairs' => [
            ['service_id' => $budi->id, 'router_id' => $router->id, 'pppoe_username' => 'budisantoso2', 'score' => 92],
        ]])->assertOk()->assertJsonPath('data.mapped_count', 1)->assertJsonPath('data.failed', []);
        $this->assertSame('budisantoso2', $budi->fresh()->connection->pppoe_username);

        $api->postJson(route('api.v1.network.mapping-suggestions.store'), ['pairs' => [
            ['service_id' => $budi->id, 'router_id' => $router->id, 'pppoe_username' => 'tidak-ada'],
        ]])->assertOk()->assertJsonPath('data.mapped_count', 0)->assertJsonPath('data.failed.0.service_id', $budi->id);
        $api->postJson(route('api.v1.network.mapping-suggestions.store'), ['pairs' => []])->assertUnprocessable();
    }

    private function withApiKey(string $permissions = ''): static
    {
        config(['services.billing_api.key' => 'test-key', 'services.billing_api.permissions' => $permissions]);

        return $this->withHeaders(['X-API-Key' => 'test-key']);
    }

    public function test_hanya_pemegang_hak_pemetaan(): void
    {
        $this->actingAs(\App\Models\User::factory()->withBillingRole(\App\Support\Permissions::COLLECTOR)->create());
        $this->get(route('network.mappings.suggestions'))->assertForbidden();
        $this->post(route('network.mappings.suggestions.store'), ['pairs' => []])->assertForbidden();
    }
}
