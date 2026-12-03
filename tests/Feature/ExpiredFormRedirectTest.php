<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * "Page Expired" (419) pada kiriman formulir harus redirect (GET), bukan halaman 419
 * yang terus muncul lagi saat di-Refresh.
 * Di test, CSRF dimatikan Laravel, jadi 419 disimulasikan dengan abort(419).
 */
class ExpiredFormRedirectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware('web')->post('/_uji/form-kedaluwarsa', fn () => abort(419));
        Route::middleware('web')->post('/portal/_uji/form-kedaluwarsa', fn () => abort(419));
    }

    public function test_guest_is_sent_to_login_and_returned_to_the_form_page_afterwards(): void
    {
        $this->from(route('customers.index'))
            ->post('/_uji/form-kedaluwarsa', ['email' => 'kasir@contoh.test', 'password' => 'rahasia'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'login lagi'))
            ->assertSessionHas('url.intended', route('customers.index'))
            ->assertSessionHasInput('email', 'kasir@contoh.test')
            ->assertSessionMissing('_old_input.password');

        // Refresh = GET halaman login biasa, bukan 419 lagi.
        $this->get(route('login'))->assertOk()->assertSee('login lagi');
    }

    public function test_logged_in_user_returns_to_form_with_input_kept_except_secrets(): void
    {
        $this->actingAs(User::factory()->create());

        $this->from(route('customers.create'))
            ->post('/_uji/form-kedaluwarsa', ['name' => 'Siti Aisyah', 'password' => 'rahasia', '_token' => 'lama'])
            ->assertRedirect(route('customers.create'))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'belum tersimpan'))
            ->assertSessionHasInput('name', 'Siti Aisyah')
            ->assertSessionMissing('_old_input.password')
            ->assertSessionMissing('_old_input._token');
    }

    public function test_expired_login_form_does_not_loop_back_to_login_as_intended_url(): void
    {
        $this->from(route('login'))->post('/_uji/form-kedaluwarsa', ['email' => 'a@b.test'])
            ->assertRedirect(route('login'))
            ->assertSessionMissing('url.intended');
    }

    public function test_external_referer_is_ignored(): void
    {
        $this->actingAs(User::factory()->create());

        $this->from('https://situs-lain.test/jebakan')->post('/_uji/form-kedaluwarsa')
            ->assertRedirect(route('billings.dashboard'));
    }

    public function test_portal_customer_goes_to_portal_login(): void
    {
        $this->post('/portal/_uji/form-kedaluwarsa')->assertRedirect(route('portal.login'));
    }

    public function test_ajax_requests_keep_plain_419_for_the_scripts(): void
    {
        $this->postJson('/_uji/form-kedaluwarsa')->assertStatus(419);
    }
}
