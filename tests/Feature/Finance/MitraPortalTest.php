<?php

namespace Tests\Feature\Finance;

use App\Models\Billing;
use App\Models\Comment;
use App\Models\CompanyBankAccount;
use App\Models\CustomerService;
use App\Models\MitraPaymentConfirmation;
use App\Models\Payment;
use App\Models\RevenueShare;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Auth\ApiAuthService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Portal mitra (permintaan pengguna 2026-12-09): dashboard tagihan belum dibayar,
 * pembayaran manual dengan bukti transfer (bank asal & rekening tujuan) yang diputuskan admin,
 * dan diskusi per tagihan antara mitra dan admin.
 */
class MitraPortalTest extends FinanceTestCase
{
    private User $account;

    private CustomerService $mitra;

    private Billing $invoice;

    private Billing $otherInvoice;

    private CompanyBankAccount $bank;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-11-06');

        $this->bank = CompanyBankAccount::create(['bank_code' => 'BCA', 'account_number' => '1234567890', 'account_name' => 'PT Skytama', 'is_active' => true]);
        $this->account = User::factory()->create(['name' => 'Akun Mitra', 'role' => 'mitra']);
        $this->mitra = $this->registerMitra('CV Mitra Portal', $this->account->id);
        $other = $this->registerMitra('CV Mitra Lain');

        $this->travelTo('2026-12-01');
        $this->post(route('mitras.invoices.store', $this->mitra), ['period' => '2026-11', 'base_price' => 5000000])->assertSessionHasNoErrors();
        $this->post(route('mitras.invoices.store', $other), ['period' => '2026-11', 'base_price' => 1000000])->assertSessionHasNoErrors();
        $this->invoice = Billing::where('customer_service_id', $this->mitra->id)->sole();
        $this->otherInvoice = Billing::where('customer_service_id', $other->id)->sole();
    }

    private function registerMitra(string $name, ?int $userId = null): CustomerService
    {
        $this->post(route('mitras.store'), array_filter([
            'name' => $name, 'bandwidth_down' => 300, 'price_per_mbps' => 10000, 'cashback_payout_day' => 10,
            'price_components' => [
                ['name' => 'Biaya admin', 'type' => 'percent', 'value' => 10, 'basis' => 'base'],
                ['name' => 'BHP USO', 'type' => 'percent', 'value' => 1.75, 'basis' => 'base'],
            ],
            'mitra_user_id' => $userId,
        ]))->assertSessionHasNoErrors();

        return CustomerService::whereHas('customer', fn ($q) => $q->where('name', $name))->sole();
    }

    private function confirmation(array $overrides = []): array
    {
        return $overrides + [
            'amount' => 5587500,
            'transfer_date' => '2026-12-01',
            'sender_bank' => 'MANDIRI',
            'sender_account_number' => '9876543210',
            'sender_account_name' => 'CV Mitra Portal',
            'destination_account_id' => $this->bank->id,
            'reference_number' => 'TRX-001',
            'proof' => UploadedFile::fake()->image('bukti.jpg'),
        ];
    }

    public function test_dashboard_lists_unpaid_invoices_banks_and_only_own_data(): void
    {
        $this->actingAs($this->account);
        $this->flushSession(); // pesan flash dari aksi admin di setUp

        $this->get(route('mitra-portal.index'))->assertOk()
            ->assertSee('Tagihan belum dibayar')->assertSee($this->invoice->invoice_number)->assertSee('5.587.500')
            ->assertSee('1234567890')->assertSee('PT Skytama')
            ->assertDontSee($this->otherInvoice->invoice_number);
        $this->get(route('mitra-portal.billings.index'))->assertOk()->assertSee($this->invoice->invoice_number)->assertSee('BHP USO');
        $this->get(route('mitra-portal.billings.show', $this->invoice))->assertOk()
            ->assertSee('Bayar &amp; kirim bukti transfer', false)->assertSee('Invoice 2 — rincian tagihan internet')->assertSee('Pertanyaan tagihan');
        $this->get(route('mitra-portal.billings.show', $this->otherInvoice))->assertNotFound();
        $this->get(route('mitra-portal.discussions'))->assertOk();
        $this->get(route('mitra-portal.shares'))->assertOk();
        $this->get(route('mitra-portal.guide'))->assertOk()->assertSee('Membayar dengan transfer')->assertSee('Rp 2.860.000')->assertDontSee('Panduan Pengguna');
        // Bahasa portal formal: tanpa istilah nego / tawar / diskusi.
        foreach (['mitra-portal.index', 'mitra-portal.billings.index', 'mitra-portal.discussions', 'mitra-portal.guide'] as $page) {
            $html = mb_strtolower($this->get(route($page))->getContent());
            foreach (['nego', 'tawar', 'diskusi'] as $word) {
                $this->assertStringNotContainsString($word, strip_tags($html), $page.' memuat kata '.$word);
            }
        }
        $this->assertStringNotContainsString('nego', mb_strtolower(strip_tags($this->get(route('mitra-portal.billings.show', $this->invoice))->getContent())));
        // Rute staf tetap tertutup bagi akun mitra.
        $this->get(route('chat.index'))->assertRedirect(route('mitra-portal.index'));
        $this->get(route('billings.show', $this->invoice))->assertRedirect(route('mitra-portal.index'));
    }

    public function test_proof_upload_is_prepared_on_phone_and_failed_upload_explains_what_to_do(): void
    {
        $this->actingAs($this->account);

        // Form memakai pengolah bukti (baca saat dipilih + perkecil foto), menerima foto apa pun & PDF.
        $this->get(route('mitra-portal.billings.show', $this->invoice))->assertOk()
            ->assertSee('data-proof-upload data-max-mb="5"', false)
            ->assertSee('accept="image/*,application/pdf"', false)
            ->assertSee('assets/js/proof-upload.js', false);

        // Upload ditolak PHP (mis. melebihi upload_max_filesize): pesan Bahasa Indonesia, bukan "failed to upload".
        $tmp = tempnam(sys_get_temp_dir(), 'proof');
        file_put_contents($tmp, 'x');
        $failed = new \Illuminate\Http\UploadedFile($tmp, 'bukti.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);
        $this->post(route('mitra-portal.confirmations.store', $this->invoice), $this->confirmation(['proof' => $failed]))
            ->assertSessionHasErrors(['proof' => 'Bukti gagal terkirim (file terlalu besar atau tidak bisa dibaca HP). Simpan foto ke galeri, pilih lagi, lalu kirim. Bisa juga kirim screenshot bukti transfer.']);
        $this->post(route('mitra-portal.confirmations.store', $this->invoice), $this->confirmation(['proof' => null]))
            ->assertSessionHasErrors(['proof' => 'Lampirkan foto / screenshot bukti transfer.']);
        $this->assertSame(0, MitraPaymentConfirmation::count());
    }

    public function test_manual_payment_confirmation_approved_records_transfer_with_banks(): void
    {
        $this->actingAs($this->account);

        // Validasi: bukti wajib, rekening tujuan wajib (ada rekening aktif), nominal ≤ sisa.
        $this->post(route('mitra-portal.confirmations.store', $this->invoice), $this->confirmation(['proof' => null]))
            ->assertSessionHasErrors('proof');
        $this->post(route('mitra-portal.confirmations.store', $this->invoice), $this->confirmation(['destination_account_id' => null]))
            ->assertSessionHasErrors('destination_account_id');
        $this->post(route('mitra-portal.confirmations.store', $this->invoice), $this->confirmation(['amount' => 9999999]))
            ->assertSessionHasErrors('amount');
        $this->post(route('mitra-portal.confirmations.store', $this->otherInvoice), $this->confirmation())->assertNotFound();

        // Kirim → menunggu; kirim lagi ditolak; batalkan → kirim ulang.
        $this->post(route('mitra-portal.confirmations.store', $this->invoice), $this->confirmation())
            ->assertSessionHasNoErrors()->assertRedirect(route('mitra-portal.billings.show', $this->invoice));
        $first = MitraPaymentConfirmation::sole();
        $this->assertSame('pending', $first->status);
        Storage::disk('local')->assertExists($first->proof_path);
        $this->post(route('mitra-portal.confirmations.store', $this->invoice), $this->confirmation())->assertSessionHas('error');
        $this->post(route('mitra-portal.confirmations.cancel', $first))->assertSessionHas('success');
        $this->assertSame('cancelled', $first->fresh()->status);
        $this->post(route('mitra-portal.confirmations.store', $this->invoice), $this->confirmation())->assertSessionHasNoErrors();
        $confirmation = MitraPaymentConfirmation::where('status', 'pending')->sole();
        // Bukti dibuka di popup (bukan tab baru) dan dikirim inline agar bisa tampil di popup.
        $proofHeader = $this->get(route('mitra-portal.confirmations.proof', $confirmation))->assertOk()->headers->get('content-disposition');
        $this->assertStringStartsWith('inline', (string) $proofHeader);
        $this->get(route('mitra-portal.billings.show', $this->invoice))
            ->assertSee('data-proof-viewer', false)->assertSee('id="proofViewerModal"', false)->assertDontSee('target="_blank" rel="noopener" class="d-block small">Lihat bukti', false);
        $this->get(route('mitra-portal.index'))->assertSee('Bukti sedang dicek');

        // Admin diberi tahu (approval).
        $this->assertTrue(UserNotification::where('user_id', $this->user->id)->where('type', 'mitra.payment_confirmation')->exists());

        // Admin: lihat di halaman mitra, tolak wajib alasan, lalu terima.
        $this->actingAs($this->user);
        $this->get(route('mitras.show', $this->mitra))->assertOk()->assertSee('Konfirmasi pembayaran dari mitra')
            ->assertSee('Mandiri · 9876543210 a.n. CV Mitra Portal')->assertSee('BCA · 1234567890');
        $this->get(route('mitras.index'))->assertOk()->assertSee('Konfirmasi pembayaran mitra menunggu dicek');
        $this->get(route('mitras.confirmations.proof', $confirmation))->assertOk();
        $this->get(route('mitras.show', $this->mitra))->assertSee('data-proof-viewer', false)->assertSee('id="proofViewerModal"', false);
        $this->post(route('mitras.confirmations.reject', $confirmation), [])->assertSessionHasErrors('decision_note');
        $this->post(route('mitras.confirmations.approve', $confirmation))->assertSessionHas('success');

        $confirmation->refresh();
        $payment = Payment::sole();
        $this->assertSame(['approved', $payment->id], [$confirmation->status, $confirmation->payment_id]);
        $this->assertSame(['transfer', 'MANDIRI', '9876543210', 'CV Mitra Portal', $this->bank->id, '2026-12-01', 'TRX-001'], [
            $payment->payment_method, $payment->sender_bank, $payment->sender_account_number, $payment->sender_account_name,
            $payment->destination_account_id, $payment->transfer_date->toDateString(), $payment->reference_number,
        ]);
        $this->assertSame('paid', $this->invoice->fresh()->status);
        $this->assertEquals(2500000, RevenueShare::sole()->amount);
        $this->post(route('mitras.confirmations.approve', $confirmation))->assertSessionHas('error');

        $task = UserNotification::where('user_id', $this->user->id)->where('type', 'mitra.payment_confirmation')->where('subject_id', $confirmation->id)->sole();
        $this->assertSame('approved', $task->approval_status);
        $this->assertNotNull($task->archived_at, 'Sudah dicek → hilang dari lonceng admin.');

        // Mitra diberi tahu dan melihat pembayaran dengan bank asal & rekening tujuan.
        $this->assertTrue(UserNotification::where('user_id', $this->account->id)->where('type', 'mitra.payment_confirmation_decided')->exists());
        $this->actingAs($this->account)->get(route('mitra-portal.billings.show', $this->invoice))->assertOk()
            ->assertSee('Lunas')->assertSee('Diterima')->assertSee('Mandiri')->assertSee('BCA 1234567890')
            ->assertDontSee('Bayar &amp; kirim bukti transfer', false);
    }

    public function test_rejected_confirmation_shows_reason_to_mitra(): void
    {
        $this->actingAs($this->account)->post(route('mitra-portal.confirmations.store', $this->invoice), $this->confirmation(['amount' => 1000000]))
            ->assertSessionHasNoErrors();
        $confirmation = MitraPaymentConfirmation::sole();

        $staff = User::factory()->create(['role' => 'staff']);
        $this->actingAs($staff)->post(route('mitras.confirmations.approve', $confirmation))->assertForbidden();

        $this->actingAs($this->user)->post(route('mitras.confirmations.reject', $confirmation), ['decision_note' => 'Dana belum masuk mutasi'])
            ->assertSessionHas('success');
        $this->assertSame('rejected', $confirmation->fresh()->status);
        $this->assertSame(0, Payment::count());
        $this->actingAs($this->account)->get(route('mitra-portal.billings.show', $this->invoice))->assertOk()
            ->assertSee('Ditolak')->assertSee('Dana belum masuk mutasi')->assertSee('Bayar &amp; kirim bukti transfer', false);
    }

    public function test_invoice_discussion_between_mitra_and_admin(): void
    {
        $this->actingAs($this->account);
        $this->post(route('comments.store', ['tagihan', $this->invoice->id]), ['body' => 'Mohon cek ulang, ada gangguan 2 hari di tanggal 10.'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('comments.store', ['tagihan', $this->otherInvoice->id]), ['body' => 'Coba'])->assertForbidden();
        $this->get(route('comments.show', ['tagihan', $this->otherInvoice->id]))->assertForbidden();
        $this->getJson(route('comments.mentionable', ['tagihan', $this->invoice->id]))->assertOk()->assertJsonCount(0, 'users');
        $this->get(route('comments.show', ['tagihan', $this->invoice->id]))->assertOk()->assertSee('Mohon cek ulang');
        $this->get(route('mitra-portal.billings.show', $this->invoice))->assertSee('Mohon cek ulang')->assertDontSee('Bahas via chat');
        $this->get(route('inbox.index'))->assertOk();
        $this->getJson(route('live.summary'))->assertOk();

        // Pengelola mitra (mitras.manage) diberi tahu walau belum ikut diskusi.
        $this->assertTrue(UserNotification::where('user_id', $this->user->id)->where('type', 'comment.created')->exists());

        // Admin membalas → mitra diberi tahu; badge diskusi di header mitra.
        $this->actingAs($this->user)->post(route('comments.store', ['tagihan', $this->invoice->id]), ['body' => 'Baik, kami cek log gangguan.'])
            ->assertSessionHasNoErrors();
        $this->get(route('mitras.show', $this->mitra))->assertSee('Diskusi (2)');
        $this->assertTrue(UserNotification::where('user_id', $this->account->id)->where('type', 'comment.created')->exists());
        $this->actingAs($this->account)->get(route('mitra-portal.discussions'))->assertOk()
            ->assertSee('Baik, kami cek log gangguan.')->assertSee('Pertanyaan tagihan, 1 belum dibaca');
        $this->assertSame(2, Comment::count());
    }

    public function test_mitra_portal_api(): void
    {
        $this->mock(ApiAuthService::class)->shouldReceive('userFromToken')->andReturn($this->account);
        $api = $this->withHeaders(['Authorization' => 'Bearer mitra-token']);

        $api->getJson('/api/v1/mitra/me/dashboard')->assertOk()
            ->assertJsonPath('data.unpaid.count', 1)->assertJsonPath('data.unpaid.outstanding', 5587500)
            ->assertJsonPath('data.unpaid.invoices.0.invoice_number', $this->invoice->invoice_number)
            ->assertJsonPath('data.bank_accounts.0.account_number', '1234567890');
        $api->getJson('/api/v1/mitra/me/bank-accounts')->assertOk()->assertJsonPath('data.destination_required', true);
        $api->getJson('/api/v1/mitra/me/invoices/'.$this->otherInvoice->id)->assertNotFound();

        $api->post('/api/v1/mitra/me/invoices/'.$this->invoice->id.'/payment-confirmations', $this->confirmation(), ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.sender_bank_label', 'Mandiri')
            ->assertJsonPath('data.destination_account.account_number', '1234567890');
        $api->postJson('/api/v1/mitra/me/invoices/'.$this->invoice->id.'/comments', ['body' => 'Bisa dicicil?'])
            ->assertCreated()->assertJsonPath('data.body', 'Bisa dicicil?');
        $api->getJson('/api/v1/mitra/me/invoices/'.$this->invoice->id)->assertOk()
            ->assertJsonPath('data.payment_confirmations.0.status', 'pending')
            ->assertJsonPath('data.comments.0.body', 'Bisa dicicil?')
            ->assertJsonCount(0, 'data.payments');
        $api->getJson('/api/v1/mitras/payment-confirmations')->assertForbidden();
    }
}
