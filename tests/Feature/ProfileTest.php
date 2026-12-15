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
            ->assertSee('Data akun')
            ->assertSee(route('profile.update'), false)
            ->assertSee('data-bs-target="#modalFotoProfil"', false); // klik foto = popup

        // form ganti password ada di tab Keamanan
        $this->actingAs($user)->get('/profile?menu=security')
            ->assertOk()
            ->assertSee(route('password.update'), false);
    }

    public function test_profile_photo_comes_from_gudang_storage(): void
    {
        config(['services.gudang.url' => '127.0.0.1:8000', 'services.gudang.public_url' => null]);
        $user = User::factory()->create(['name' => 'M. Al Yusril Efendi', 'photo' => 'photos/abc.jpg']);

        $this->assertSame('http://127.0.0.1:8000/storage/photos/abc.jpg', $user->photoUrl());
        $this->assertSame('ME', $user->initials()); // kata pertama + terakhir

        config(['services.gudang.public_url' => 'https://gudang.example.com/']);
        $this->assertSame('https://gudang.example.com/storage/photos/abc.jpg', $user->photoUrl());

        $user->photo = 'https://cdn.example.com/u/1.png';
        $this->assertSame('https://cdn.example.com/u/1.png', $user->photoUrl());

        $user->photo = 'photos/abc.jpg';
        $user->save();

        $this->actingAs($user)->get('/profile')
            ->assertOk()
            ->assertSee('src="https://gudang.example.com/storage/photos/abc.jpg"', false)
            ->assertDontSee('Foto profil belum ada');
    }

    public function test_profile_without_photo_shows_initials(): void
    {
        $user = User::factory()->create(['name' => 'Sukma', 'photo' => null]);

        $this->assertNull($user->photoUrl());

        $this->actingAs($user)->get('/profile')
            ->assertOk()
            ->assertSee('Foto profil belum ada')
            ->assertSee('>S</span>', false);
    }
}
