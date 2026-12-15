<?php

namespace Tests\Feature\Finance;

use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Akun Gudang ber-role mitra yang belum pernah login ke Billing tetap bisa ditautkan di Mitra Reseller:
 * users lokal diisi dari Gudang GET /api/get-user-mitra (ApiAuthService::syncMitraAccounts).
 */
class MitraAccountSyncTest extends FinanceTestCase
{
    private int $calls = 0;

    private function fakeGudangMitra($response): void
    {
        config(['services.gudang.url' => 'http://gudang.test']);
        Http::fake(['http://gudang.test/api/get-user-mitra' => function (Request $request) use ($response) {
            $this->calls++;
            $this->assertSame('Bearer tok-admin', $request->header('Authorization')[0] ?? null);

            return $response;
        }]);
    }

    private function asAdminWithToken(): static
    {
        return $this->withSession(['api_token' => 'tok-admin', 'gudang_checked_at' => now()->timestamp]);
    }

    public function test_mitra_account_that_never_logged_in_can_be_linked(): void
    {
        $this->fakeGudangMitra(Http::response([
            ['id' => 9101, 'name' => 'Mitra Belum Login', 'email' => 'mitra9101@uji.test', 'role' => 'mitra', 'status' => 'aktif', 'nohp' => '0812', 'alamat' => 'Jl. A'],
            ['id' => 9102, 'name' => 'Mitra Nonaktif', 'email' => 'mitra9102@uji.test', 'role' => 'mitra', 'status' => 'nonaktif'],
            ['id' => 9103, 'name' => 'Bukan Mitra', 'email' => 'staf9103@uji.test', 'role' => 'staff', 'status' => 'aktif'],
        ]));
        $this->assertFalse(User::where('master_user_id', 9101)->exists());

        $this->asAdminWithToken()->get(route('mitras.create'))->assertOk()
            ->assertSee('Mitra Belum Login')->assertDontSee('Mitra Nonaktif')->assertDontSee('Bukan Mitra');

        $account = User::where('master_user_id', 9101)->sole();
        $this->assertTrue($account->isMitraAccount());
        $this->assertFalse($account->hasBillingAccess(), 'akun mitra tidak mendapat akses staf');
        $this->assertFalse(User::where('master_user_id', 9103)->exists(), 'akun non-mitra tidak disalin lewat jalur ini');

        $this->asAdminWithToken()->post(route('mitras.store'), ['name' => 'CV Mitra Baru', 'mitra_user_id' => $account->id, 'bandwidth_down' => 10])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($account->id, \App\Models\Customer::where('name', 'CV Mitra Baru')->value('mitra_user_id'));

        // Akses User juga menampilkannya; Gudang tidak dipanggil ulang dalam 5 menit
        $this->asAdminWithToken()->get(route('users.index', ['role' => '_mitra']))->assertOk()->assertSee('Mitra Belum Login');
        $this->assertSame(1, $this->calls);
    }

    public function test_old_gudang_without_endpoint_keeps_local_list(): void
    {
        User::factory()->create(['name' => 'Mitra Pernah Login', 'role' => 'mitra']);
        $this->fakeGudangMitra(Http::response(['message' => 'Not Found'], 404));

        $this->asAdminWithToken()->get(route('mitras.create'))->assertOk()->assertSee('Mitra Pernah Login');
    }

    public function test_gudang_down_does_not_break_the_page(): void
    {
        User::factory()->create(['name' => 'Mitra Pernah Login', 'role' => 'mitra']);
        $this->fakeGudangMitra(Http::response('error', 500));

        $this->asAdminWithToken()->get(route('mitras.create'))->assertOk()->assertSee('Mitra Pernah Login');
    }
}
