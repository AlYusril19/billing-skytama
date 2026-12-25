<?php

namespace Tests\Feature\Appearance;

use App\Models\User;
use App\Models\UserTheme;
use App\Services\Appearance\ThemeService;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Finance\FinanceTestCase;

/** Tema tampilan per pengguna: penyimpanan, atribut <html>, dan CSS yang dibuat otomatis. */
class ThemeTest extends FinanceTestCase
{
    private const PAGE = 'billings.dashboard';

    /** Request berikutnya membaca ulang database, seperti request sungguhan. */
    private function freshRequest(): static
    {
        app()->forgetScopedInstances();

        return $this;
    }

    public function test_default_user_gets_panel_without_theme_css(): void
    {
        $this->get(route(self::PAGE))->assertOk()
            ->assertSee('id="theme-panel"', false)
            ->assertSee('assets/css/appearance.css', false)
            ->assertDontSee('id="theme-css"', false)
            ->assertDontSee('data-mode="', false);
    }

    public function test_choice_is_saved_and_applied_on_next_page_load(): void
    {
        $this->putJson(route('theme.update'), ['mode' => 'dark'])->assertOk()->assertJsonPath('settings.mode', 'dark');
        $this->freshRequest()->putJson(route('theme.update'), ['accent' => '#0F8A5F', 'card' => 'border', 'sidebar' => 'dark', 'navbar' => 'hidden', 'width' => 'wide'])
            ->assertOk()
            ->assertJsonPath('settings', ['mode' => 'dark', 'accent' => '#0f8a5f', 'card' => 'border', 'sidebar' => 'dark', 'navbar' => 'hidden', 'width' => 'wide']);

        $html = $this->freshRequest()->get(route(self::PAGE))->assertOk()->getContent();
        $tag = substr($html, strpos($html, '<html'), strpos($html, '<head>') - strpos($html, '<html'));
        foreach (['data-mode="dark"', 'data-card="border"', 'data-sidebar="dark"', 'data-navbar="hidden"', 'data-width="wide"', '--th-p:15,138,95;'] as $expected) {
            $this->assertStringContainsString($expected, $tag);
        }
        $this->assertStringContainsString('id="theme-css"', $html);
    }

    public function test_theme_belongs_to_one_user_only(): void
    {
        $this->putJson(route('theme.update'), ['mode' => 'dark'])->assertOk();

        $other = User::factory()->withBillingRole('admin')->create();
        $this->freshRequest()->actingAs($other)->get(route(self::PAGE))->assertOk()->assertDontSee('id="theme-css"', false);
        $this->assertSame(1, UserTheme::count());
    }

    public function test_reset_returns_to_default_and_removes_the_row(): void
    {
        $this->putJson(route('theme.update'), ['mode' => 'dark'])->assertOk();
        $this->freshRequest()->putJson(route('theme.update'), ['reset' => true])->assertOk()->assertJsonPath('settings', ThemeService::DEFAULTS);
        $this->assertSame(0, UserTheme::count());

        // memilih kembali nilai bawaan satu per satu juga tidak menyisakan baris
        $this->putJson(route('theme.update'), ['width' => 'wide'])->assertOk();
        $this->putJson(route('theme.update'), ['width' => 'compact'])->assertOk();
        $this->assertSame(0, UserTheme::count());
    }

    public function test_unknown_values_are_rejected(): void
    {
        foreach ([['mode' => 'neon'], ['accent' => 'red;}'], ['accent' => '#fff'], ['navbar' => ['a']], ['card' => 'x'], ['sidebar' => 'x'], ['width' => 'x']] as $payload) {
            $this->putJson(route('theme.update'), $payload)->assertUnprocessable();
        }
        $this->assertSame(0, UserTheme::count());
    }

    public function test_guest_cannot_save_and_mitra_account_can(): void
    {
        $mitra = User::factory()->create(['role' => 'mitra']);
        $this->assertTrue($mitra->isMitraAccount());
        $this->actingAs($mitra)->putJson(route('theme.update'), ['mode' => 'dark'])->assertOk();
        $this->freshRequest()->get(route('mitra-portal.index'))->assertOk()->assertSee('data-mode="dark"', false);

        auth()->guard('web')->logout();
        $this->putJson(route('theme.update'), ['mode' => 'dark'])->assertUnauthorized();
    }

    public function test_damaged_row_or_missing_table_falls_back_to_default(): void
    {
        UserTheme::create(['user_id' => auth()->id(), 'settings' => ['mode' => '"><script>', 'accent' => 5]]);
        $this->freshRequest()->get(route(self::PAGE))->assertOk()->assertDontSee('id="theme-css"', false);

        Schema::drop('user_themes');
        $this->freshRequest()->get(route(self::PAGE))->assertOk()->assertDontSee('id="theme-css"', false);
    }

    public function test_any_accent_stays_readable(): void
    {
        $white = [255, 255, 255];
        foreach ([...array_keys(ThemeService::ACCENTS), '#ffffff', '#000000', '#ffff00', '#00ff00', '#ff0000', '#c0c0c0', '#0000ff'] as $hex) {
            $shades = ThemeService::shades($hex);
            $this->assertGreaterThanOrEqual(4.0, ThemeService::contrast($shades['p'], $white), $hex);
            $this->assertGreaterThanOrEqual(4.5, ThemeService::contrast($shades['pt'], $white), $hex);
            $this->assertGreaterThanOrEqual(5.5, ThemeService::contrast($shades['ptd'], ThemeService::DARK_CARD), $hex);
        }
        $this->assertSame([105, 108, 255], ThemeService::shades(ThemeService::DEFAULTS['accent'])['p'], 'ungu bawaan tidak bergeser');
    }

    public function test_appearance_css_has_the_default_accent(): void
    {
        $css = file_get_contents(public_path('assets/css/appearance.css'));
        foreach (ThemeService::shades(ThemeService::DEFAULTS['accent']) as $name => $rgb) {
            $this->assertStringContainsString("--th-{$name}: ".implode(',', $rgb).';', $css);
        }
    }

    public function test_theme_css_only_applies_to_screens_so_prints_keep_their_colors(): void
    {
        $this->putJson(route('theme.update'), ['mode' => 'dark'])->assertOk();
        $html = $this->freshRequest()->get(route(self::PAGE))->getContent();
        preg_match_all('#<link[^>]+(?:appearance|theme)\.css[^>]*>#', $html, $links);
        $this->assertCount(2, $links[0]);
        foreach ($links[0] as $link) {
            $this->assertStringContainsString('media="screen"', $link);
        }
    }

    public function test_theme_css_matches_its_sources(): void
    {
        // CSS Sneat, CSS aplikasi, atau <style> halaman diubah tanpa `php artisan theme:css` = mode gelap tertinggal
        $output = tempnam(sys_get_temp_dir(), 'theme');
        try {
            $this->artisan('theme:css', ['--output' => $output])->assertSuccessful();
            $read = fn (string $path) => md5(str_replace("\r\n", "\n", file_get_contents($path)));
            $this->assertSame($read($output), $read(public_path('assets/css/theme.css')), 'jalankan: php artisan theme:css');
        } finally {
            unlink($output);
        }
    }
}
