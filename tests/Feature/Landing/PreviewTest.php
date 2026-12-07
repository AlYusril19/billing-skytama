<?php

namespace Tests\Feature\Landing;

use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Landing\Models\AddonService;
use Landing\Models\PackageDisplay;
use Landing\Models\Post;
use Landing\Models\Promo;
use Spatie\Permission\Models\Role;

/** Pratinjau isian form admin landing (belum disimpan) memakai tampilan situs publik. */
class PreviewTest extends LandingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_new_post_preview_renders_public_page_without_saving(): void
    {
        $this->actingAs($this->admin())->post(route('landing.admin.posts.preview'), [
            'title' => 'Berita Pratinjau', 'category' => 'acara', 'status' => 'draft',
            'body' => '<h2>Sub judul</h2><p>Isi <strong>tebal</strong></p><script>alert(1)</script>',
            'event_location' => 'Balai Desa', 'image' => $this->png('sampul.png'),
        ])->assertOk()
            ->assertSee('Mode pratinjau')
            ->assertSee('<meta name="robots" content="noindex">', false)
            ->assertSee('Berita Pratinjau')
            ->assertSee('<h2>Sub judul</h2><p>Isi <strong>tebal</strong></p>', false)
            ->assertSee('Balai Desa')
            ->assertSee('src="data:image/png;base64,', false)
            ->assertDontSee('alert(1)', false);

        $this->assertSame(0, Post::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_edit_preview_uses_form_values_and_keeps_record_unchanged(): void
    {
        $post = Post::create(['title' => 'Lama', 'slug' => 'lama', 'category' => 'berita', 'body' => 'Isi lama', 'image' => 'landing/posts/x.png', 'status' => 'published', 'published_at' => now()->subDay()]);

        $this->actingAs($this->admin())->put(route('landing.admin.posts.preview.edit', $post), [
            'title' => 'Judul Baru', 'category' => 'berita', 'body' => '<p>Isi baru</p>', 'remove_image' => '1',
        ])->assertOk()->assertSee('Judul Baru')->assertSee('<p>Isi baru</p>', false)->assertDontSee('landing/posts/x.png', false);

        $this->assertSame('Lama', $post->fresh()->title);
        $this->assertSame('Isi lama', $post->fresh()->body);
    }

    public function test_service_promo_and_package_previews(): void
    {
        $admin = $this->admin();
        $package = $this->package(30, 250000);

        $this->actingAs($admin)->post(route('landing.admin.services.preview'), [
            'name' => 'Pasang CCTV', 'category' => 'Keamanan', 'contact_target' => 'admin', 'description' => '<ul><li>Kamera HD</li></ul>',
        ])->assertOk()->assertSee('Pasang CCTV')->assertSee('<ul><li>Kamera HD</li></ul>', false);

        $this->actingAs($admin)->post(route('landing.admin.promos.preview'), [
            'title' => 'Promo Natal', 'starts_at' => now()->format('Y-m-d\TH:i'), 'package_ids' => [$package->id], 'description' => '<p><em>Diskon</em></p>',
        ])->assertOk()->assertSee('Promo Natal')->assertSee('<em>Diskon</em>', false)->assertSee('Paket 30 Mbps')->assertSee('Rp250.000');

        $this->actingAs($admin)->post(route('landing.admin.promos.preview'), ['title' => 'Promo Kosong'])
            ->assertOk()->assertSee('Belum ada paket Aktif yang dipilih')->assertDontSee('style="margin-top:22px">Ambil Promo</a>', false);

        // Harga & nama tetap dari Billing walau form mengirim nilai lain.
        $this->actingAs($admin)->put(route('landing.admin.packages.preview', $package), [
            'status' => PackageDisplay::STATUS_HIDDEN, 'tagline' => 'Cepat sekali', 'highlights' => "Unlimited\nGratis router",
            'extra_info' => '<p>Info <strong>penting</strong></p>', 'monthly_price' => 1, 'name' => 'Palsu',
        ])->assertOk()->assertSee('Cepat sekali')->assertSee('Gratis router')->assertSee('<strong>penting</strong>', false)
            ->assertSee('Rp250.000')->assertDontSee('Palsu')->assertSee('tidak tampil di website');

        $this->assertSame(0, AddonService::count());
        $this->assertSame(0, Promo::count());
        $this->assertNotSame('Cepat sekali', PackageDisplay::firstWhere('service_package_id', $package->id)->tagline);
    }

    public function test_preview_requires_matching_permission_and_forms_show_button(): void
    {
        $role = Role::create(['name' => 'marketing-viewer', 'guard_name' => 'web']);
        $role->givePermissionTo('landing.view');
        $viewer = User::factory()->withBillingRole('marketing-viewer')->create();

        $this->actingAs($viewer)->post(route('landing.admin.posts.preview'), ['title' => 'x'])->assertForbidden();
        $this->actingAs($viewer)->post(route('landing.admin.services.preview'), ['name' => 'x'])->assertForbidden();

        $admin = $this->admin();
        foreach ([route('landing.admin.posts.create') => route('landing.admin.posts.preview'),
            route('landing.admin.services.create') => route('landing.admin.services.preview'),
            route('landing.admin.promos.create') => route('landing.admin.promos.preview')] as $form => $preview) {
            $this->actingAs($admin)->get($form)->assertOk()
                ->assertSee('formaction="'.$preview.'"', false)->assertSee('formtarget="landing-preview"', false);
        }
    }
}
