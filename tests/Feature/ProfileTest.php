<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_shows_gudang_data_and_password_form(): void
    {
        $user = User::factory()->create(['name' => 'Budi Admin']);

        $this->actingAs($user)
            ->get('/profile')
            ->assertOk()
            ->assertSee('Budi Admin')
            ->assertSee('dikelola di aplikasi Gudang')
            ->assertSee(route('password.update'), false);
    }
}
