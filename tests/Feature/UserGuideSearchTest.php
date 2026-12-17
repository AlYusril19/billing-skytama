<?php

namespace Tests\Feature;

use App\Http\Controllers\UserGuideController;
use App\Models\Collector;
use App\Models\User;
use App\Support\Permissions;
use App\Support\UserGuides;
use Tests\Feature\Finance\FinanceTestCase;

/**
 * Pencarian Panduan Pengguna (permintaan 2026-12-17): indeks & hasil hanya dari panduan
 * yang boleh dibaca user, anchor judul, sorotan kata, tautan antar-panduan, daftar isi.
 */
class UserGuideSearchTest extends FinanceTestCase
{
    public function test_superadmin_search_index_contains_every_guide_with_heading_anchors(): void
    {
        $json = $this->getJson(route('guide.search-index'))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->json();

        $this->assertSame(array_keys(UserGuides::GUIDES), array_keys($json['guides']));
        $this->assertSame(route('guide.show', 'kasir'), $json['guides']['kasir']['url']);

        $section = collect($json['sections'])->firstWhere('h', 'Mencetak invoice');
        $this->assertNotNull($section);
        $this->assertSame(['g' => 'kasir', 'id' => 'mencetak-invoice', 'l' => 2], array_intersect_key($section, array_flip(['g', 'id', 'l'])));
        $this->assertStringContainsString('Jendela cetak browser', $section['t']);
        $this->assertStringNotContainsString('<', $section['t'], 'teks indeks tanpa HTML');
    }

    public function test_search_index_and_results_never_include_guides_the_user_cannot_read(): void
    {
        $operator = User::factory()->withBillingRole(Permissions::OPERATOR)->create();
        $allowed = array_keys(UserGuides::for($operator));
        $this->assertContains('kasir', $allowed);
        $this->assertNotContains('superadmin', $allowed);

        $json = $this->actingAs($operator)->getJson(route('guide.search-index'))->assertOk()->json();
        $this->assertSame($allowed, array_keys($json['guides']));
        $this->assertSame([], array_values(array_diff(array_unique(array_column($json['sections'], 'g')), $allowed)));
        $this->assertStringNotContainsString('Klien API', json_encode($json, JSON_UNESCAPED_UNICODE));

        // "Klien API" hanya ada di panduan superadmin.
        $this->assertNotSame([], UserGuides::search($this->user, 'klien api'));
        $this->actingAs($operator)->get(route('guide.search', ['q' => 'klien api']))->assertOk()
            ->assertSee('Tidak ada hasil untuk')
            ->assertDontSee('Superadmin: akses &amp; pengaturan', false);

        // Hasil server = hanya panduan yang boleh.
        foreach (UserGuides::search($operator, 'tagihan') as $result) {
            $this->assertContains($result['guide'], $allowed);
        }
    }

    public function test_search_page_highlights_terms_and_links_to_the_section_anchor(): void
    {
        $response = $this->get(route('guide.search', ['q' => 'Cetak invoice']))->assertOk();

        $response->assertSee('<mark>Cetak</mark>', false)
            ->assertSee(route('guide.show', ['guide' => 'kasir', 'sorot' => 'Cetak invoice']).'#mencetak-invoice', false)
            ->assertSee('data-guide-search', false)
            ->assertSee('assets/js/guide.js', false);

        // Judul yang cocok diberi nilai lebih tinggi daripada isi.
        $first = UserGuides::search($this->user, 'cetak invoice')[0];
        $this->assertSame('Mencetak invoice', $first['heading']);

        $this->get(route('guide.search', ['q' => 'zzqxyy tidakada']))->assertOk()->assertSee('Tidak ada hasil untuk “zzqxyy tidakada”', false);
        $this->get(route('guide.search', ['q' => 'a']))->assertOk()->assertSee('Kata kunci terlalu pendek');
        $this->get(route('guide.search'))->assertOk()->assertSee('Ketik kata kunci');
    }

    public function test_highlight_and_terms_escape_html_and_ignore_case(): void
    {
        $this->assertSame(['jatuh', 'tempo'], UserGuides::terms('  Jatuh  TEMPO, a '));
        $this->assertSame('&lt;b&gt; <mark>Jatuh</mark> <mark>tempo</mark>', UserGuides::highlight('<b> Jatuh tempo', ['jatuh', 'tempo']));
        $this->assertSame('<mark>Café</mark>', UserGuides::highlight('Café', ['cafe']));
        $this->assertSame('… kata kunci di sini', UserGuides::snippet(str_repeat('x ', 50).'kata kunci di sini', ['kata'], 0));
    }

    public function test_show_page_has_anchored_headings_toc_and_search(): void
    {
        $response = $this->get(route('guide.show', 'admin'))->assertOk();

        $response->assertSee('<h2 id="2a-mencetak-invoice">', false)
            ->assertSee('data-toc-link="2a-mencetak-invoice"', false)
            ->assertSee('Di halaman ini')
            ->assertSee('menit baca')
            ->assertSee('data-guide-fold-all', false)
            ->assertSee('<div class="guide-table"><table>', false)
            // tautan antar-panduan diarahkan ke halaman panduannya
            ->assertSee('href="'.route('guide.show', 'kasir').'#mencetak-invoice"', false);
    }

    public function test_cross_guide_links_become_plain_text_when_target_is_not_allowed(): void
    {
        // Admin melihat panduan admin, tetapi tidak panduan superadmin.
        $admin = User::factory()->withBillingRole(Permissions::ADMIN)->create();
        $this->assertTrue(UserGuides::allows($admin, UserGuides::GUIDES['admin']));
        $this->assertFalse(UserGuides::allows($admin, UserGuides::GUIDES['superadmin']));

        $this->actingAs($admin)->get(route('guide.show', 'admin'))->assertOk()
            ->assertDontSee(route('guide.show', 'superadmin'), false)
            ->assertSee('<span class="guide-link-off">Superadmin</span>', false);
    }

    public function test_every_cross_guide_anchor_points_to_an_existing_heading(): void
    {
        foreach (UserGuides::GUIDES as $key => $guide) {
            preg_match_all('#\]\((\d{2}-[a-z0-9-]+\.md)(?:\#([A-Za-z0-9_-]+))?\)#', file_get_contents(UserGuides::path($guide['file'])), $links, PREG_SET_ORDER);
            foreach ($links as $link) {
                $target = UserGuides::keyForFile($link[1]);
                if ($target === null) {
                    continue; // mis. 13-portal-mitra.md: bukan panduan staf, tampil sebagai teks
                }
                if (isset($link[2])) {
                    $ids = array_column(UserGuides::document($target)['toc'], 'id');
                    $this->assertContains($link[2], $ids, "{$guide['file']} → {$link[1]}#{$link[2]}");
                }
            }
        }
    }

    public function test_collector_sees_field_guide_in_search_only_when_registered_active(): void
    {
        $field = User::factory()->withBillingRole(Permissions::COLLECTOR)->create();
        $sections = fn () => array_unique(array_column($this->actingAs($field)->getJson(route('guide.search-index'))->json('sections'), 'g'));

        $this->assertNotContains('petugas', $sections());
        Collector::create(['user_id' => $field->id, 'is_active' => true]);
        $this->assertContains('petugas', $sections());
    }

    public function test_index_page_shows_search_and_only_topics_with_results(): void
    {
        $this->get(route('guide.index'))->assertOk()
            ->assertSee('Cari di panduan')
            ->assertSee('data-guide-topic="cetak invoice"', false)
            ->assertSee(route('guide.search-index'), false);

        // Kasir: topik hanya ditawarkan bila ada hasilnya di panduan yang boleh ia baca.
        $cashier = User::factory()->withBillingRole(Permissions::CASHIER)->create();
        $page = $this->actingAs($cashier)->get(route('guide.index'))->assertOk()
            ->assertSee('data-guide-topic="cetak ulang kwitansi"', false);
        $hidden = 0;
        foreach (UserGuideController::TOPICS as $topic) {
            $has = UserGuides::mentions($cashier, $topic);
            $hidden += $has ? 0 : 1;
            $has ? $page->assertSee('data-guide-topic="'.$topic.'"', false) : $page->assertDontSee('data-guide-topic="'.$topic.'"', false);
        }
        $this->assertGreaterThan(0, $hidden, 'ada topik yang tidak ditawarkan ke kasir');
    }

    public function test_guests_and_mitra_accounts_cannot_use_staff_guide_search(): void
    {
        $mitra = User::factory()->create(['role' => 'mitra']);
        $this->actingAs($mitra)->getJson(route('guide.search-index'))->assertForbidden();
        $this->actingAs($mitra)->get(route('guide.search', ['q' => 'invoice']))->assertRedirect()->assertDontSee('Mencetak invoice');

        auth()->logout();
        $this->getJson(route('guide.search-index'))->assertUnauthorized();
        $this->get(route('guide.search', ['q' => 'invoice']))->assertRedirect();
    }
}
