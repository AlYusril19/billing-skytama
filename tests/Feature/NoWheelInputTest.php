<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/** Skrip pencegah scroll mengubah isian harus termuat di layout petugas/mitra dan portal pelanggan. */
class NoWheelInputTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    public function test_script_is_loaded_in_staff_and_portal_layouts(): void
    {
        $this->assertFileExists(public_path('assets/js/no-wheel-input.js'));
        $this->get(route('portal.login'))->assertOk()->assertSee('assets/js/no-wheel-input.js', false);
        $this->actingAs($this->makeUser())->get(route('deposits.create'))
            ->assertOk()->assertSee('assets/js/no-wheel-input.js', false);
    }
}
