<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Profil Saya: biodata & ID Telegram (PUT /api/user/update) dan foto (POST /api/user/profile-update)
 * disimpan ke Gudang dengan token sesi, lalu salinan lokal ikut diperbarui.
 */
class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.gudang.url' => 'http://gudang.test']);
    }

    private function fakeGudang(int $status = 200): void
    {
        Http::fake(function (Request $request) use ($status) {
            $this->sent[] = $request;
            if ($status !== 200) {
                return Http::response(['message' => 'gagal', 'errors' => ['nohp' => ['No HP tidak valid.']]], $status);
            }

            return str_ends_with($request->url(), '/api/user/profile-update')
                ? Http::response(['message' => 'Foto profil berhasil diperbarui!', 'photo_url' => '/storage/photos/baru.jpg'])
                : Http::response(['message' => 'Profile updated successfully!']);
        });
    }

    private function as(User $user): static
    {
        return $this->actingAs($user)->withSession(['api_token' => 'tok-sesi', 'gudang_checked_at' => now()->timestamp]);
    }

    public function test_biodata_saved_to_gudang_and_local_copy(): void
    {
        $this->fakeGudang();
        $user = User::factory()->create(['name' => 'Lama', 'nohp' => '0811']);

        $this->as($user)->from('/profile?menu=account')->put(route('profile.update'), [
            'name' => 'Budi Baru', 'nohp' => '0857', 'alamat' => 'Jl. Mawar 1', 'tanggal_lahir' => '1990-05-01',
            'email' => 'tidak-dipakai@contoh.test', 'role' => 'superadmin',
        ])->assertRedirect('/profile?menu=account')->assertSessionHas('status', 'profile-updated');

        $req = $this->sent[0];
        $this->assertSame('PUT', $req->method());
        $this->assertSame('http://gudang.test/api/user/update', $req->url());
        $this->assertSame('Bearer tok-sesi', $req->header('Authorization')[0]);
        $this->assertSame(['name' => 'Budi Baru', 'nohp' => '0857', 'alamat' => 'Jl. Mawar 1', 'tanggal_lahir' => '1990-05-01'], $req->data(), 'email & role tidak dikirim');

        $user->refresh();
        $this->assertSame('Budi Baru', $user->name);
        $this->assertSame('0857', $user->nohp);
        $this->assertNotSame('tidak-dipakai@contoh.test', $user->email);
    }

    public function test_telegram_tab_only_changes_telegram(): void
    {
        $this->fakeGudang();
        $user = User::factory()->create(['name' => 'Tetap']);

        $this->as($user)->put(route('profile.update'), ['id_telegram' => '123456789'])->assertSessionHas('status', 'profile-updated');

        $this->assertSame(['id_telegram' => '123456789'], $this->sent[0]->data());
        $this->assertSame('123456789', $user->fresh()->id_telegram);
        $this->assertSame('Tetap', $user->fresh()->name);
    }

    public function test_gudang_rejection_is_shown_and_nothing_saved_locally(): void
    {
        $this->fakeGudang(422);
        $user = User::factory()->create(['nohp' => '0811']);

        $this->as($user)->put(route('profile.update'), ['nohp' => 'xx'])->assertSessionHasErrors('nohp');
        $this->assertSame('0811', $user->fresh()->nohp);
    }

    public function test_photo_is_squared_compressed_and_sent_to_gudang(): void
    {
        $this->fakeGudang();
        $user = User::factory()->create(['photo' => null]);

        $this->as($user)->post(route('profile.photo'), ['photo' => UploadedFile::fake()->image('kamera.png', 1600, 900)])
            ->assertSessionHas('status', 'photo-updated');

        $req = $this->sent[0];
        $this->assertSame('http://gudang.test/api/user/profile-update', $req->url());
        $this->assertTrue($req->isMultipart());
        $foto = collect($req->data())->firstWhere('name', 'photo');
        $info = getimagesizefromstring($foto['contents']);
        $this->assertSame([600, 600, IMAGETYPE_JPEG], [$info[0], $info[1], $info[2]], 'dipotong persegi 600 px, JPEG');
        $this->assertSame('photos/baru.jpg', $user->fresh()->photo);
    }

    public function test_gudang_down_keeps_old_data(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('down'));
        $user = User::factory()->create(['photo' => 'photos/lama.jpg']);

        $this->as($user)->post(route('profile.photo'), ['photo' => UploadedFile::fake()->image('a.jpg', 300, 300)])
            ->assertSessionHas('error');
        $this->assertSame('photos/lama.jpg', $user->fresh()->photo);
    }

    public function test_profile_tabs_render(): void
    {
        $user = User::factory()->create();

        foreach (['account' => 'Data akun', 'notification' => 'Notifikasi Telegram', 'security' => 'Ganti Password'] as $menu => $judul) {
            $this->actingAs($user)->get('/profile?menu='.$menu)->assertOk()->assertSee($judul)->assertSee('modalFotoProfil');
        }
    }
}
