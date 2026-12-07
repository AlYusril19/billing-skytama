<?php

namespace Tests\Feature\Landing;

use App\Models\Customer;
use App\Models\CustomerService;
use App\Services\PublicCatalog\PublicCatalogService;
use Landing\Models\AddonService;
use Landing\Models\Banner;
use Landing\Models\GalleryItem;
use Landing\Models\PackageDisplay;
use Landing\Models\Post;
use Landing\Models\Promo;

/** Phase 13 — situs publik: paket dari Billing, status publikasi, promo, banner, berita. */
class PublicSiteTest extends LandingTestCase
{
    public function test_all_public_pages_render(): void
    {
        $this->package();
        AddonService::create(['name' => 'Pemasangan CCTV', 'slug' => 'cctv', 'category' => 'Keamanan', 'contact_target' => 'sales', 'is_active' => true]);
        Post::create(['title' => 'Lowongan Teknisi', 'slug' => 'lowongan-teknisi', 'category' => 'karir', 'body' => 'Isi', 'status' => 'published', 'published_at' => now()->subDay()]);
        GalleryItem::create(['category' => 'Tower dan Radio', 'image' => 'landing/gallery/a.png', 'is_active' => true]);

        foreach (['/site', '/site/paket', '/site/layanan', '/site/layanan/cctv', '/site/berita', '/site/berita/lowongan-teknisi', '/site/galeri', '/site/daftar', '/site/sitemap.xml', '/site/robots.txt'] as $url) {
            $this->get($url)->assertOk();
        }

        $this->get('/site')->assertSee('Skynet Media Utama')->assertSee('Pemasangan CCTV')->assertSee('Lowongan Teknisi');
    }

    public function test_price_and_name_always_come_from_billing(): void
    {
        $package = $this->package(30, 220000);
        $slug = PackageDisplay::first()->slug;

        $this->get('/site/paket')->assertSee('Paket 30 Mbps')->assertSee('Rp220.000');

        // Harga diubah di Billing → landing ikut (tidak ada salinan harga di modul landing).
        $package->update(['monthly_price' => 250000]);
        PublicCatalogService::forget();

        $this->get('/site/paket')->assertSee('Rp250.000')->assertDontSee('Rp220.000');
        $this->get('/site/paket/'.$slug)->assertOk()->assertSee('Rp250.000');
    }

    public function test_only_active_display_and_active_billing_packages_are_offered(): void
    {
        $this->package(10, 120000, PackageDisplay::STATUS_ACTIVE);
        $this->package(20, 150000, PackageDisplay::STATUS_HIDDEN);
        $this->package(30, 220000, PackageDisplay::STATUS_ARCHIVED);
        $this->package(40, 300000, PackageDisplay::STATUS_ACTIVE, billingActive: false);
        $this->package(50, 400000, null); // belum diatur di landing

        $response = $this->get('/site/paket')->assertOk();
        $response->assertSee('Paket 10 Mbps');
        foreach ([20, 30, 40, 50] as $speed) {
            $response->assertDontSee("Paket {$speed} Mbps");
        }

        $archivedSlug = PackageDisplay::where('status', 'archived')->value('slug');
        $this->get('/site/paket/'.$archivedSlug)->assertNotFound();
        $this->getJson('/api/v1/landing/public/packages')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_archiving_package_on_landing_does_not_touch_billing_or_customer_services(): void
    {
        $admin = $this->admin();
        $package = $this->package(20, 150000);
        $customer = Customer::create([
            'customer_code' => 'CUS900001', 'name' => 'Pelanggan Lama', 'phone' => '081200000001', 'address' => 'Jl. A',
            'nik' => '3500000000000001', 'google_maps_url' => 'https://maps.google.com/?q=1,1', 'status' => 'active',
        ]);
        $service = CustomerService::create([
            'customer_id' => $customer->id, 'service_package_id' => $package->id, 'service_number' => 'SRV-L1',
            'status' => 'active', 'monthly_price' => 150000, 'activation_date' => now()->subMonth()->toDateString(),
        ]);
        $before = [$package->fresh()->toArray(), $service->fresh()->toArray()];

        $this->actingAs($admin)->put(route('landing.admin.packages.update', $package), ['status' => 'archived'])
            ->assertRedirect(route('landing.admin.packages.index'));

        $this->assertSame('archived', PackageDisplay::where('service_package_id', $package->id)->value('status'));
        $this->assertEquals($before, [$package->fresh()->toArray(), $service->fresh()->toArray()]);
        $this->get('/site/paket')->assertDontSee('Paket 20 Mbps');
    }

    public function test_promo_shows_only_when_active_and_within_period(): void
    {
        $package = $this->package(30, 220000);
        $running = Promo::create(['title' => 'Promo Merdeka', 'slug' => 'promo-merdeka', 'status' => 'active', 'starts_at' => now()->subDay(), 'ends_at' => now()->addWeek()]);
        $running->packages()->sync([$package->id]);
        $expired = Promo::create(['title' => 'Promo Lebaran', 'slug' => 'promo-lebaran', 'status' => 'active', 'starts_at' => now()->subMonth(), 'ends_at' => now()->subDay()]);
        $expired->packages()->sync([$package->id]);
        $draft = Promo::create(['title' => 'Promo Draft', 'slug' => 'promo-draft', 'status' => 'draft', 'starts_at' => now()->subDay()]);
        $draft->packages()->sync([$package->id]);

        $this->get('/site')->assertSee('Promo Merdeka')->assertDontSee('Promo Lebaran')->assertDontSee('Promo Draft');
        $this->get('/site/promo/promo-merdeka')->assertOk()->assertSee('Rp220.000');
        $this->get('/site/promo/promo-lebaran')->assertNotFound();

        // Paket diarsipkan → promo tidak lagi menawarkan paket itu.
        PackageDisplay::where('service_package_id', $package->id)->first()->update(['status' => 'archived']);
        $this->get('/site')->assertDontSee('Promo Merdeka');
    }

    public function test_banner_respects_active_flag_and_schedule(): void
    {
        Banner::create(['title' => 'Banner Tayang', 'image' => 'landing/banners/a.png', 'is_active' => true]);
        Banner::create(['title' => 'Banner Nonaktif', 'image' => 'landing/banners/b.png', 'is_active' => false]);
        Banner::create(['title' => 'Banner Nanti', 'image' => 'landing/banners/c.png', 'is_active' => true, 'starts_at' => now()->addDay()]);
        Banner::create(['title' => 'Banner Lewat', 'image' => 'landing/banners/d.png', 'is_active' => true, 'ends_at' => now()->subHour()]);

        $this->get('/site')->assertSee('Banner Tayang')->assertDontSee('Banner Nonaktif')->assertDontSee('Banner Nanti')->assertDontSee('Banner Lewat');
    }

    public function test_only_published_posts_are_visible(): void
    {
        Post::create(['title' => 'Berita Terbit', 'slug' => 'terbit', 'category' => 'berita', 'body' => 'a', 'status' => 'published', 'published_at' => now()->subHour()]);
        Post::create(['title' => 'Berita Draft', 'slug' => 'draft', 'category' => 'berita', 'body' => 'a', 'status' => 'draft']);
        Post::create(['title' => 'Berita Arsip', 'slug' => 'arsip', 'category' => 'berita', 'body' => 'a', 'status' => 'archived', 'published_at' => now()->subDay()]);
        Post::create(['title' => 'Berita Terjadwal', 'slug' => 'terjadwal', 'category' => 'berita', 'body' => 'a', 'status' => 'published', 'published_at' => now()->addDay()]);

        $this->get('/site/berita')->assertSee('Berita Terbit')->assertDontSee('Berita Draft')->assertDontSee('Berita Arsip')->assertDontSee('Berita Terjadwal');
        foreach (['draft', 'arsip', 'terjadwal'] as $slug) {
            $this->get('/site/berita/'.$slug)->assertNotFound();
        }
    }

    public function test_post_body_safe_html_is_rendered_and_dangerous_html_removed(): void
    {
        Post::create(['title' => 'XSS', 'slug' => 'xss', 'category' => 'berita', 'status' => 'published', 'published_at' => now()->subHour(),
            'body' => '<p>Info <strong>penting</strong></p><script>alert(1)</script><img src="x" onerror="alert(2)"><a href="javascript:alert(3)">klik</a>']);
        Post::create(['title' => 'Teks', 'slug' => 'teks', 'category' => 'berita', 'status' => 'published', 'published_at' => now()->subHour(),
            'body' => "Teks lama dengan <tag> palsu\n\nParagraf kedua"]);

        $this->get('/site/berita/xss')->assertOk()
            ->assertSee('<p>Info <strong>penting</strong></p>', false)
            ->assertDontSee('alert(1)', false)->assertDontSee('onerror', false)->assertDontSee('javascript:', false);

        $this->get('/site/berita/teks')->assertOk()
            ->assertSee('<p>Teks lama dengan &lt;tag&gt; palsu</p>', false)->assertSee('<p>Paragraf kedua</p>', false);
    }

    public function test_login_button_follows_current_host_not_app_url(): void
    {
        config(['app.url' => 'http://localhost']);
        Post::create(['title' => 'Info', 'slug' => 'info', 'category' => 'berita', 'body' => 'Isi', 'status' => 'published', 'published_at' => now()->subHour()]);

        foreach (['/site', '/site/layanan', '/site/berita/info'] as $page) {
            $this->get('http://172.15.8.22:8081'.$page)->assertOk()
                ->assertSee('href="http://172.15.8.22:8081/portal/login"', false)
                ->assertDontSee('http://localhost/portal/login', false);
        }

        config(['landing.portal_url' => 'https://portal.example.test/masuk']);
        $this->get('/site/layanan')->assertSee('href="https://portal.example.test/masuk"', false);
    }

    public function test_post_cover_can_be_enlarged_and_related_posts_are_compact(): void
    {
        Post::create(['title' => 'Utama', 'slug' => 'utama', 'category' => 'berita', 'body' => 'Isi', 'image' => 'landing/posts/a.png', 'status' => 'published', 'published_at' => now()->subHour()]);
        Post::create(['title' => 'Berita Lain', 'slug' => 'lain', 'category' => 'acara', 'body' => 'Isi', 'status' => 'published', 'published_at' => now()->subHours(2)]);

        $this->get('/site/berita/utama')->assertOk()
            ->assertSee('class="cover" data-full="'.asset('storage/landing/posts/a.png').'"', false)
            ->assertSee('class="related-list"', false)
            ->assertSee('Berita Lain')
            ->assertSee('Semua berita');
    }

    public function test_public_apis_expose_only_public_fields(): void
    {
        $this->package(20, 150000);

        $this->getJson('/api/v1/public/company')->assertOk()->assertJsonPath('data.name', 'Skynet Media Utama')
            ->assertJsonMissingPath('data.billing_day');
        $this->getJson('/api/v1/public/packages')->assertOk()->assertJsonPath('data.0.monthly_price', 150000)
            ->assertJsonMissingPath('data.0.created_by');

        $home = $this->getJson('/api/v1/landing/public/home')->assertOk();
        $home->assertJsonPath('data.packages.0.name', 'Paket 20 Mbps')
            ->assertJsonPath('data.company.name', 'Skynet Media Utama')
            ->assertJsonMissingPath('data.packages.0.sort_order')
            ->assertJsonMissingPath('data.packages.0.created_by');
    }

    public function test_landing_does_not_break_billing_root_redirect(): void
    {
        $this->get('/')->assertRedirect('/dashboard');
    }
}
