<?php

namespace Tests\Feature;

use App\Models\Billing;
use App\Models\User;
use App\Support\Permissions;
use Tests\Feature\Collection\CollectionTestCase;

/** Popup profil rekan: klik foto/nama di komentar & header chat. Data kerja saja, tanpa data pribadi. */
class ProfilRekanTest extends CollectionTestCase
{
    private User $operator;

    private User $kasir;

    private Billing $billing;

    protected function setUp(): void
    {
        parent::setUp();
        $customer = $this->customerIn('Kalikatir');
        $this->generateBillings($this->nov);
        $this->billing = $this->billingOf($customer, $this->nov);
        $this->operator = User::factory()->withBillingRole(Permissions::OPERATOR)->create(['name' => 'Opi']);
        $this->kasir = User::factory()->withBillingRole(Permissions::CASHIER)->create([
            'name' => 'Kasi Rahma', 'email' => 'kasi@uji.test', 'nohp' => '081234', 'status' => 'aktif',
            'alamat' => 'Jl. Rahasia 9', 'id_telegram' => '555666',
        ]);
    }

    private function profilDi(string $html, string $nama): array
    {
        preg_match_all('/data-profil-rekan="([^"]+)"/', $html, $m);
        foreach ($m[1] as $json) {
            $p = json_decode(html_entity_decode($json, ENT_QUOTES), true);
            if (($p['name'] ?? null) === $nama) {
                return $p;
            }
        }
        $this->fail("Tombol profil {$nama} tidak ditemukan");
    }

    public function test_komentar_bisa_diklik_untuk_popup_profil(): void
    {
        $this->actingAs($this->operator)->post(route('comments.store', ['tagihan', $this->billing->id]), ['body' => 'Sudah dicek'])->assertSessionHasNoErrors();
        $this->kasir->update(['email' => 'lain@uji.test', 'nohp' => null, 'alamat' => null, 'id_telegram' => null]);
        $this->operator->update(['email' => 'kasi@uji.test', 'nohp' => '081234', 'status' => 'aktif', 'alamat' => 'Jl. Rahasia 9', 'id_telegram' => '555666']);

        $html = $this->actingAs($this->admin)->get(route('billings.show', $this->billing))
            ->assertOk()->assertSee('modalProfilRekan')->getContent();

        $p = $this->profilDi($html, 'Opi');
        $this->assertSame('kasi@uji.test', $p['email']);
        $this->assertSame('081234', $p['nohp']);
        $this->assertSame('aktif', $p['status']);
        $this->assertNotEmpty($p['role']);
        $this->assertArrayNotHasKey('alamat', $p);
        $this->assertArrayNotHasKey('id_telegram', $p);
        $this->assertStringNotContainsString('Jl. Rahasia 9', $html);
        $this->assertStringNotContainsString('555666', $html);
    }

    public function test_header_chat_bisa_diklik_untuk_popup_profil(): void
    {
        $this->actingAs($this->operator)->post(route('chat.start', $this->kasir->id))->assertRedirect();
        $url = $this->actingAs($this->operator)->post(route('chat.start', $this->kasir->id))->headers->get('Location');

        $html = $this->actingAs($this->operator)->get($url)->assertOk()->getContent();
        $this->assertSame('081234', $this->profilDi($html, 'Kasi Rahma')['nohp']);
    }
}
