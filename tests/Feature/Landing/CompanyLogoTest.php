<?php

namespace Tests\Feature\Landing;

use App\Models\Configuration;
use App\Services\PublicCatalog\PublicCatalogService;
use Illuminate\Support\Facades\Cache;

/** Logo perusahaan dari Konfigurasi Billing tampil di landing, baik hasil unggah maupun URL lengkap. */
class CompanyLogoTest extends LandingTestCase
{
    private function setLogo(?string $value): void
    {
        Configuration::where('key', 'company_logo')->update(['value' => $value]);
        Cache::flush();
    }

    public function test_uploaded_logo_path_becomes_storage_url_on_landing(): void
    {
        $this->setLogo('configurations/abc.png');
        $url = asset('storage/configurations/abc.png');

        $this->assertSame($url, app(PublicCatalogService::class)->company()['logo']);
        $this->get('/site')->assertOk()
            ->assertSee('<img src="'.$url.'"', false)
            ->assertSee('<link rel="icon" href="'.$url.'">', false);
        $this->getJson('/api/v1/public/company')->assertJsonPath('data.logo', $url);
    }

    public function test_absolute_url_and_empty_logo_are_kept(): void
    {
        $this->setLogo('https://cdn.example.com/logo.png');
        $this->assertSame('https://cdn.example.com/logo.png', app(PublicCatalogService::class)->company()['logo']);

        $this->setLogo('');
        $this->assertNull(app(PublicCatalogService::class)->company()['logo']);
        $this->get('/site')->assertOk()->assertDontSee('class="brand-logo"', false);
    }

    public function test_logo_path_with_storage_prefix_is_not_doubled(): void
    {
        $this->assertSame(asset('storage/x/logo.png'), PublicCatalogService::logoUrl('/storage/x/logo.png'));
    }
}
