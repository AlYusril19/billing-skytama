<?php

namespace Tests\Feature\Landing;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Landing\Models\AddonService;
use Landing\Models\PackageDisplay;
use Landing\Models\Post;
use Landing\Models\Promo;
use Landing\Support\RichText;
use Spatie\Permission\Models\Role;

/** Konten editor teks kaya (TinyMCE): sanitasi server, tampilan publik, upload gambar editor. */
class RichContentTest extends LandingTestCase
{
    private const DIRTY = '<h2 style="text-align:center;color:red">Judul</h2>'
        .'<p onclick="steal()">Halo <strong>tebal</strong> <em>miring</em> <a href="javascript:alert(1)">jahat</a> <a href="https://skytama.com" target="_blank">aman</a></p>'
        .'<script>alert("xss")</script><style>body{display:none}</style>'
        .'<img src="/storage/landing/editor/a.jpg" alt="foto" onerror="steal()"><img src="data:image/svg+xml;base64,AAAA">'
        .'<iframe src="https://evil.test"></iframe><form action="https://evil.test"><input name="x"></form>'
        .'<ul><li>satu</li></ul><table><tbody><tr><td>sel</td></tr></tbody></table>';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_sanitizer_keeps_safe_formatting_and_drops_dangerous_markup(): void
    {
        $clean = RichText::clean(self::DIRTY);

        foreach (['<h2 style="text-align:center;">Judul</h2>', '<strong>tebal</strong>', '<em>miring</em>', '<ul><li>satu</li></ul>',
            '<td>sel</td>', 'src="/storage/landing/editor/a.jpg"', 'alt="foto"', 'href="https://skytama.com"', 'rel="noreferrer noopener"'] as $kept) {
            $this->assertStringContainsString($kept, $clean);
        }
        foreach (['<script', 'alert("xss")', '<style', 'onclick', 'onerror', 'javascript:', 'data:image', '<iframe', '<form', '<input', 'color:red'] as $dropped) {
            $this->assertStringNotContainsString($dropped, $clean);
        }
    }

    public function test_plain_text_is_kept_and_rendered_as_escaped_paragraphs(): void
    {
        $this->assertSame("Baris & <satu>\n\nDua", RichText::clean("Baris & <satu>\n\nDua"));
        $this->assertSame("<p>Baris &amp; &lt;satu&gt;</p>\n<p>Dua</p>", (string) RichText::render("Baris & <satu>\n\nDua"));
        $this->assertNull(RichText::clean('<p><br></p><script>x</script>'));
        $this->assertSame(['Judul', 'Halo tebal miring jahat aman', 'satu', 'sel'], RichText::paragraphs(self::DIRTY));
    }

    public function test_post_body_safe_html_is_shown_and_dangerous_html_removed(): void
    {
        $this->actingAs($this->admin())->post(route('landing.admin.posts.store'), [
            'title' => 'Berita Kaya', 'category' => 'berita', 'status' => 'published', 'body' => self::DIRTY,
        ])->assertRedirect();

        $post = Post::firstWhere('title', 'Berita Kaya');
        $this->assertStringNotContainsString('<script', $post->body);
        $this->assertStringContainsString('<strong>tebal</strong>', $post->body);

        // Data lama/impor yang tidak lewat form tetap disanitasi saat tampil.
        $post->forceFill(['body' => self::DIRTY])->saveQuietly();

        $this->get('/site/berita/'.$post->slug)->assertOk()
            ->assertSee('<strong>tebal</strong>', false)
            ->assertSee('<ul><li>satu</li></ul>', false)
            ->assertDontSee('alert("xss")', false)
            ->assertDontSee('onclick', false)
            ->assertDontSee('javascript:alert', false)
            ->assertDontSee('evil.test', false);
    }

    public function test_body_with_only_dangerous_markup_is_rejected_as_empty(): void
    {
        $this->actingAs($this->admin())->post(route('landing.admin.posts.store'), [
            'title' => 'Kosong', 'category' => 'berita', 'status' => 'draft', 'body' => '<script>alert(1)</script>',
        ])->assertSessionHasErrors('body');

        $this->assertSame(0, Post::count());
    }

    public function test_service_promo_and_package_rich_fields_are_sanitized(): void
    {
        $admin = $this->admin();
        $package = $this->package();

        $this->actingAs($admin)->post(route('landing.admin.services.store'), [
            'name' => 'CCTV', 'category' => 'Keamanan', 'contact_target' => 'admin', 'description' => self::DIRTY,
        ])->assertRedirect();
        $this->actingAs($admin)->post(route('landing.admin.promos.store'), [
            'title' => 'Promo Kaya', 'status' => 'active', 'starts_at' => now()->subDay()->format('Y-m-d H:i'),
            'package_ids' => [$package->id], 'description' => self::DIRTY,
        ])->assertRedirect();
        $this->actingAs($admin)->put(route('landing.admin.packages.update', $package), [
            'status' => PackageDisplay::STATUS_ACTIVE, 'slug' => 'paket-kaya', 'extra_info' => self::DIRTY,
        ])->assertRedirect();

        $service = AddonService::firstWhere('name', 'CCTV');
        $promo = Promo::firstWhere('title', 'Promo Kaya');
        $display = PackageDisplay::firstWhere('service_package_id', $package->id);
        foreach ([$service->description, $promo->description, $display->extra_info] as $stored) {
            $this->assertStringContainsString('<strong>tebal</strong>', $stored);
            $this->assertStringNotContainsString('<script', $stored);
            $this->assertStringNotContainsString('onclick', $stored);
        }

        foreach (['/site/layanan/'.$service->slug, '/site/promo/'.$promo->slug, '/site/paket/paket-kaya'] as $url) {
            $this->get($url)->assertOk()->assertSee('<strong>tebal</strong>', false)->assertDontSee('alert("xss")', false);
        }

        $this->getJson('/api/v1/landing/public/services')->assertOk()
            ->assertJsonPath('data.0.description_html', fn ($html) => str_contains($html, '<strong>tebal</strong>') && ! str_contains($html, 'script'));
    }

    public function test_editor_image_upload_stores_on_public_disk_and_returns_location(): void
    {
        $response = $this->actingAs($this->admin())
            ->postJson(route('landing.admin.editor-images.store'), ['file' => $this->png('gambar asli.png')])
            ->assertCreated();

        $path = $response->json('path');
        $this->assertMatchesRegularExpression('#^landing/editor/\d{4}/\d{2}/[A-Za-z0-9]{32}\.png$#', $path);
        $this->assertSame('/storage/'.$path, $response->json('location'));
        Storage::disk('public')->assertExists($path);
    }

    public function test_editor_image_upload_validates_type_size_and_permission(): void
    {
        $admin = $this->admin();
        $url = route('landing.admin.editor-images.store');

        $this->actingAs($admin)->postJson($url, ['file' => UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->actingAs($admin)->postJson($url, ['file' => UploadedFile::fake()->createWithContent('x.php', '<?php echo 1;')])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->actingAs($admin)->postJson($url, ['file' => $this->png('besar.png', config('landing.upload.max_kb') + 10)])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->actingAs($admin)->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('file');

        $role = Role::create(['name' => 'marketing-viewer', 'guard_name' => 'web']);
        $role->givePermissionTo('landing.view');
        $viewer = User::factory()->withBillingRole('marketing-viewer')->create();
        $this->actingAs($viewer)->postJson($url, ['file' => $this->png()])->assertForbidden();

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_admin_forms_load_self_hosted_editor_with_existing_content(): void
    {
        $admin = $this->admin();
        $post = Post::create(['title' => 'Lama', 'slug' => 'lama', 'category' => 'berita', 'body' => "Paragraf satu\n\nParagraf <dua>"]);

        $this->actingAs($admin)->get(route('landing.admin.posts.edit', $post))->assertOk()
            ->assertSee('vendor/tinymce/tinymce.min.js', false)
            ->assertSee('data-rich-editor', false)
            ->assertSee(route('landing.admin.editor-images.store'), false)
            // Teks lama diubah jadi paragraf HTML, lalu di-escape di dalam textarea.
            ->assertSee('&lt;p&gt;Paragraf satu&lt;/p&gt;', false)
            ->assertSee('Paragraf &amp;lt;dua&amp;gt;', false);

        $this->assertFileExists(public_path('vendor/tinymce/tinymce.min.js'));
        $this->assertFileExists(public_path('vendor/tinymce/license.md'));
    }
}
