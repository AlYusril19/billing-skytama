<?php

namespace Tests\Feature\Landing;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Landing\Models\AddonService;
use Landing\Models\Banner;
use Landing\Models\GalleryItem;
use Landing\Models\PackageDisplay;
use Landing\Models\Post;
use Landing\Models\Promo;
use Landing\Support\LandingSettings;
use Spatie\Permission\Models\Role;

/** Phase 13 — Konfigurasi Landing Page: permission, upload aman, CRUD, API admin. */
class AdminToolsTest extends LandingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_admin_can_open_every_landing_admin_page(): void
    {
        $admin = $this->admin();
        $package = $this->package();
        $banner = Banner::create(['title' => 'B', 'image' => 'landing/banners/x.png']);
        $promo = Promo::create(['title' => 'P', 'slug' => 'p', 'status' => 'draft', 'starts_at' => now()]);
        $service = AddonService::create(['name' => 'CCTV', 'slug' => 'cctv', 'category' => 'Keamanan']);
        $post = Post::create(['title' => 'T', 'slug' => 't', 'category' => 'berita', 'body' => 'x']);
        $item = GalleryItem::create(['category' => 'Tower', 'image' => 'landing/gallery/x.png']);

        foreach ([
            route('landing.admin.index'), route('landing.admin.banners.index'), route('landing.admin.banners.create'), route('landing.admin.banners.edit', $banner),
            route('landing.admin.packages.index'), route('landing.admin.packages.edit', $package),
            route('landing.admin.promos.index'), route('landing.admin.promos.create'), route('landing.admin.promos.edit', $promo),
            route('landing.admin.services.index'), route('landing.admin.services.create'), route('landing.admin.services.edit', $service),
            route('landing.admin.posts.index'), route('landing.admin.posts.create'), route('landing.admin.posts.edit', $post),
            route('landing.admin.gallery.index'), route('landing.admin.gallery.edit', $item),
        ] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }

        $this->actingAs($admin)->get(route('billings.dashboard'))->assertSee('<div>Landing Page</div>', false);
    }

    public function test_package_list_renders_many_packages_with_promo_and_states(): void
    {
        $admin = $this->admin();
        $promoted = $this->package(30, 220000);
        $this->package(20, 150000, PackageDisplay::STATUS_ARCHIVED);
        $this->package(10, 120000, null);
        $this->package(50, 400000, PackageDisplay::STATUS_ACTIVE, billingActive: false);
        Promo::create(['title' => 'Promo Desa', 'slug' => 'promo-desa', 'status' => 'active', 'starts_at' => now()->subDay()])
            ->packages()->sync([$promoted->id]);

        $this->actingAs($admin)->get(route('landing.admin.packages.index'))->assertOk()
            ->assertSee('Paket 10 Mbps')->assertSee('Paket 50 Mbps')->assertSee('Promo Desa')
            ->assertSee('Tidak tampil (nonaktif di Billing)');
    }

    public function test_operator_without_landing_permission_is_forbidden_in_backend(): void
    {
        $operator = $this->operator();

        $this->actingAs($operator)->get(route('landing.admin.index'))->assertForbidden();
        $this->actingAs($operator)->post(route('landing.admin.banners.store'), ['title' => 'X', 'image' => $this->png()])->assertForbidden();
        $this->actingAs($operator)->put(route('landing.admin.settings.update'), ['whatsapp_admin' => '0811'])->assertForbidden();
        $this->assertSame(0, Banner::count());
        $this->actingAs($operator)->get(route('billings.dashboard'))->assertDontSee('<div>Landing Page</div>', false);
    }

    public function test_view_only_role_cannot_manage(): void
    {
        $role = Role::create(['name' => 'marketing-viewer', 'guard_name' => 'web']);
        $role->givePermissionTo('landing.view');
        $user = User::factory()->withBillingRole('marketing-viewer')->create();

        $this->actingAs($user)->get(route('landing.admin.banners.index'))->assertOk()->assertDontSee('Tambah Banner');
        $this->actingAs($user)->get(route('landing.admin.banners.create'))->assertForbidden();
        $this->actingAs($user)->post(route('landing.admin.posts.store'), ['title' => 'x'])->assertForbidden();
    }

    public function test_banner_upload_is_stored_with_random_name_and_audited(): void
    {
        $this->actingAs($this->admin())->post(route('landing.admin.banners.store'), [
            'title' => 'Internet Desa', 'subtitle' => 'Cepat', 'image' => $this->png('../../etc/passwd.png'),
            'button_label' => 'Lihat Paket', 'button_url' => '#paket', 'sort_order' => 1, 'is_active' => '1',
        ])->assertRedirect(route('landing.admin.banners.index'));

        $banner = Banner::firstOrFail();
        $this->assertMatchesRegularExpression('#^landing/banners/\d{4}/\d{2}/[A-Za-z0-9]{32}\.png$#', $banner->image);
        Storage::disk('public')->assertExists($banner->image);
        $this->assertTrue(AuditLog::where('module', 'landing')->where('event', 'like', '%created%')->exists());
    }

    public function test_large_banner_is_resized_when_gd_is_available(): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('Ekstensi GD tidak aktif.');
        }

        $image = imagecreatetruecolor(3000, 1200);
        ob_start();
        imagejpeg($image, null, 90);
        $file = UploadedFile::fake()->createWithContent('besar.jpg', ob_get_clean());

        $this->actingAs($this->admin())->post(route('landing.admin.banners.store'), ['title' => 'Besar', 'image' => $file])->assertRedirect();

        [$width, $height] = getimagesizefromstring(Storage::disk('public')->get(Banner::firstOrFail()->image));
        $this->assertSame([1920, 768], [$width, $height]);
    }

    public function test_landing_permissions_are_listed_on_role_page_and_held_by_superadmin(): void
    {
        $this->assertSame(
            ['landing.view', 'landing.settings', 'landing.banners', 'landing.services', 'landing.posts', 'landing.gallery', 'landing.promos', 'landing.packages'],
            array_keys(Permissions::GROUPS['landing']['permissions'])
        );
        $this->assertTrue(Role::findByName('superadmin')->hasPermissionTo('landing.packages'));

        $superadmin = User::factory()->create();
        $this->actingAs($superadmin)->get(route('roles.create'))->assertOk()
            ->assertSee('Landing Page')->assertSee('Kelola tampilan &amp; status publikasi paket di landing page', false);
    }

    public function test_upload_rejects_non_images_svg_oversize_and_unsafe_links(): void
    {
        $admin = $this->admin();
        $cases = [
            ['image' => UploadedFile::fake()->createWithContent('shell.php.png', '<?php echo 1;')],
            ['image' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>')],
            ['image' => $this->png('besar.png', 2100)],
        ];
        foreach ($cases as $case) {
            $this->actingAs($admin)->post(route('landing.admin.banners.store'), ['title' => 'X'] + $case)->assertSessionHasErrors('image');
        }

        $this->actingAs($admin)->post(route('landing.admin.banners.store'), [
            'title' => 'X', 'image' => $this->png(), 'button_label' => 'Klik', 'button_url' => 'javascript:alert(1)',
        ])->assertSessionHasErrors('button_url');

        $this->assertSame(0, Banner::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_replacing_and_deleting_image_cleans_up_old_file(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('landing.admin.services.store'), [
            'name' => 'Pemasangan CCTV', 'category' => 'Keamanan', 'contact_target' => 'sales', 'image' => $this->png(),
        ])->assertRedirect();
        $service = AddonService::firstOrFail();
        $old = $service->image;
        $this->assertSame('pemasangan-cctv', $service->slug);

        $this->actingAs($admin)->put(route('landing.admin.services.update', $service), [
            'name' => 'Pemasangan CCTV', 'category' => 'Keamanan', 'contact_target' => 'admin', 'image' => $this->png(), 'is_active' => '1',
        ])->assertRedirect();
        Storage::disk('public')->assertMissing($old);

        $this->actingAs($admin)->delete(route('landing.admin.services.destroy', $service->fresh()))->assertRedirect();
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_post_lifecycle_draft_publish_archive(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('landing.admin.posts.store'), [
            'title' => 'Pemasangan CCTV Hemat', 'category' => 'berita', 'body' => "Paragraf satu.\n\nParagraf dua.", 'status' => 'draft',
        ])->assertRedirect();
        $post = Post::firstOrFail();
        $this->assertNull($post->published_at);
        $this->get('/site/berita/'.$post->slug)->assertNotFound();

        $this->actingAs($admin)->post(route('landing.admin.posts.status', $post), ['status' => 'published'])->assertRedirect();
        $this->assertNotNull($post->fresh()->published_at);
        $this->get('/site/berita/'.$post->slug)->assertOk()->assertSee('Paragraf dua.');

        $this->actingAs($admin)->post(route('landing.admin.posts.status', $post), ['status' => 'archived']);
        $this->get('/site/berita/'.$post->slug)->assertNotFound();
    }

    public function test_gallery_multi_upload_archive_restore_and_force_delete(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('landing.admin.gallery.store'), [
            'images' => [$this->png('a.png'), $this->png('b.png'), $this->png('c.png')], 'category' => 'Tower dan Radio',
        ])->assertRedirect();
        $this->assertSame(3, GalleryItem::count());

        $item = GalleryItem::first();
        $this->actingAs($admin)->delete(route('landing.admin.gallery.archive', $item))->assertRedirect();
        $this->assertSoftDeleted($item);
        Storage::disk('public')->assertExists($item->image);

        $this->actingAs($admin)->post(route('landing.admin.gallery.restore', $item))->assertRedirect();
        $this->assertNotSoftDeleted($item);

        // Hapus permanen hanya untuk foto yang sudah diarsipkan.
        $this->actingAs($admin)->delete(route('landing.admin.gallery.force-delete', $item))->assertSessionHas('error');
        $item->delete();
        $this->actingAs($admin)->delete(route('landing.admin.gallery.force-delete', $item))->assertSessionHas('success');
        Storage::disk('public')->assertMissing($item->image);
        $this->assertSame(2, GalleryItem::count());
    }

    public function test_promo_only_accepts_packages_active_on_landing(): void
    {
        $admin = $this->admin();
        $active = $this->package(30, 220000);
        $hidden = $this->package(20, 150000, PackageDisplay::STATUS_HIDDEN);

        $this->actingAs($admin)->post(route('landing.admin.promos.store'), [
            'title' => 'Promo Akhir Tahun', 'starts_at' => now()->subDay()->format('Y-m-d\TH:i'), 'status' => 'active', 'package_ids' => [$hidden->id],
        ])->assertSessionHasErrors('package_ids.0');

        $this->actingAs($admin)->post(route('landing.admin.promos.store'), [
            'title' => 'Promo Akhir Tahun', 'starts_at' => now()->subDay()->format('Y-m-d\TH:i'), 'status' => 'active', 'package_ids' => [$active->id],
        ])->assertRedirect(route('landing.admin.promos.index'));

        $this->assertSame([$active->id], Promo::firstOrFail()->packages()->pluck('service_packages.id')->all());
        $this->get('/site')->assertSee('Promo Akhir Tahun');
        $this->assertSame('220000.00', (string) $active->fresh()->monthly_price);
    }

    public function test_package_display_saves_marketing_info_only(): void
    {
        $admin = $this->admin();
        $package = $this->package(50, 300000, null);

        $this->actingAs($admin)->put(route('landing.admin.packages.update', $package), [
            'status' => 'active', 'tagline' => 'Untuk gamer', 'badge' => 'Terlaris',
            'highlights' => "Unlimited\nPing stabil\n\n", 'facilities' => "Router WiFi\nInstalasi 100 m",
            // Field Billing dikirim paksa → harus diabaikan.
            'monthly_price' => 1, 'name' => 'Hack',
        ])->assertRedirect();

        $display = PackageDisplay::firstOrFail();
        $this->assertSame(['Unlimited', 'Ping stabil'], $display->highlights);
        $this->assertSame('paket-50-mbps', $display->slug);
        $this->assertSame('Paket 50 Mbps', $package->fresh()->name);
        $this->assertSame('300000.00', (string) $package->fresh()->monthly_price);
        $this->get('/site/paket/paket-50-mbps')->assertOk()->assertSee('Untuk gamer')->assertSee('Router WiFi');
    }

    public function test_settings_validate_whatsapp_number_and_maps_url(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->put(route('landing.admin.settings.update'), ['whatsapp_admin' => 'abc', 'maps_embed_url' => 'https://evil.test/x'])
            ->assertSessionHasErrors(['whatsapp_admin', 'maps_embed_url']);

        $this->actingAs($admin)->put(route('landing.admin.settings.update'), [
            'whatsapp_admin' => '0857-5555-6574', 'use_whatsapp_gateway' => '0', 'coverage_areas' => "Kalikatir\nGondang",
        ])->assertRedirect(route('landing.admin.index'));

        $settings = app(LandingSettings::class);
        $this->assertSame('0857-5555-6574', $settings->get('whatsapp_admin'));
        $this->assertFalse($settings->enabled('use_whatsapp_gateway'));
        $this->get('/site')->assertSee('Kalikatir')->assertSee('wa.me/6285755556574', false);
    }

    public function test_admin_api_uses_same_permissions(): void
    {
        $admin = $this->admin();
        $this->withHeaders($this->bearerFor($admin))->postJson('/api/v1/landing/banners', ['title' => 'API Banner', 'image' => $this->png()])
            ->assertCreated()->assertJsonPath('data.title', 'API Banner');
        $this->withHeaders($this->bearerFor($admin))->getJson('/api/v1/landing/banners')->assertOk()->assertJsonCount(1, 'data');

        $operator = $this->operator();
        $this->withHeaders($this->bearerFor($operator))->getJson('/api/v1/landing/banners')->assertForbidden();

        // API key default hanya baca (*.view).
        config(['services.billing_api.key' => 'kunci-uji']);
        $this->withHeaders(['X-API-Key' => 'kunci-uji'])->getJson('/api/v1/landing/posts')->assertOk();
        $this->withHeaders(['X-API-Key' => 'kunci-uji'])->postJson('/api/v1/landing/posts', ['title' => 'x'])->assertForbidden();
    }
}
