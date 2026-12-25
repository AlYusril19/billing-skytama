<?php

namespace Tests\Feature\Collection;

use App\Http\Controllers\Collection\OfflineAppController;
use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\CollectionAssignment;
use App\Models\CollectionReceipt;
use App\Models\CollectionSyncItem;
use App\Models\CollectionSyncState;
use App\Models\CollectionVisit;
use App\Models\Collector;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\PaymentService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Offline-first: unduhan, sinkronisasi idempotent, konflik, pemantauan admin. */
class OfflineSyncTest extends CollectionTestCase
{
    private User $budi;

    private CollectionAssignment $task;

    private Billing $billing;

    protected function setUp(): void
    {
        parent::setUp();
        // Siang hari: "30 menit lalu" tidak boleh jatuh ke hari kemarin.
        $this->travelTo(today()->setTime(12, 0));

        $customer = $this->customerIn('Kalikatir');
        $this->generateBillings($this->nov);
        $this->budi = $this->collector('Budi');
        $this->assignments()->assign($this->nov, [$customer->id], $this->budi->id, null, $this->admin);
        $this->task = CollectionAssignment::active()->sole();
        $this->billing = $this->billingOf($customer, $this->nov);
    }

    /** Satu transaksi offline lewat route web PWA. */
    private function sync(array $data = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->budi)->post(route('collection.app.sync'), array_merge([
            'client_uuid' => (string) Str::uuid(),
            'assignment_id' => $this->task->id,
            'recorded_at' => now()->subMinutes(30)->toIso8601String(),
            'outcome' => 'paid', 'amount' => 150000, 'received_at' => today()->toDateString(), 'payment_method' => 'cash',
            'app_version' => '1.0.0',
        ], $data), ['Accept' => 'application/json']);
    }

    public function test_snapshot_contains_tasks_for_active_collector_only(): void
    {
        $res = $this->actingAs($this->budi)->getJson(route('collection.app.snapshot'))->assertOk();
        $res->assertJsonPath('data.user.id', $this->budi->id)
            ->assertJsonCount(1, 'data.tasks')
            ->assertJsonPath('data.tasks.0.id', $this->task->id)
            ->assertJsonPath('data.tasks.0.available', 150000)
            ->assertJsonPath('data.tasks.0.billings.0.available', 150000)
            ->assertJsonPath('data.permissions.receive_payment', true)
            ->assertJsonPath('data.period.id', $this->nov->id);
        $this->assertStringNotContainsString('token', strtolower(json_encode($res->json('data.user'))));
        $this->assertNotNull(CollectionSyncState::where('user_id', $this->budi->id)->value('last_snapshot_at'));

        // Setoran pending (petugas mana pun) mengurangi sisa yang bisa ditagih.
        $this->sync(['amount' => 50000, 'reason' => 'Sisanya minggu depan'])->assertCreated();
        $this->actingAs($this->budi)->getJson(route('collection.app.snapshot'))->assertJsonPath('data.tasks.0.available', 100000);

        // Bukan petugas aktif → ditolak.
        $this->actingAs($this->admin)->getJson(route('collection.app.snapshot'))->assertForbidden();
        Collector::where('user_id', $this->budi->id)->update(['is_active' => false]);
        $this->actingAs($this->budi->fresh())->getJson(route('collection.app.snapshot'))->assertForbidden();
    }

    public function test_offline_payment_becomes_pending_receipt_with_device_time_and_billing_stays_unpaid(): void
    {
        $uuid = (string) Str::uuid();
        $recorded = now()->subHours(3)->startOfMinute();

        // received_at mengikuti tanggal pencatatan: bila tes jalan sebelum pukul 03.00,
        // "3 jam lalu" jatuh di hari kemarin dan "hari ini" akan (benar) ditolak.
        $this->sync([
            'client_uuid' => $uuid,
            'recorded_at' => $recorded->toIso8601String(),
            'received_at' => $recorded->toDateString(),
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.duplicate', false);

        $visit = CollectionVisit::sole();
        $this->assertSame($uuid, $visit->client_uuid);
        $this->assertSame('offline', $visit->channel);
        $this->assertSame('collected', $visit->status);
        $this->assertTrue($visit->visited_at->equalTo($recorded));
        $this->assertTrue($visit->device_recorded_at->equalTo($recorded));
        $this->assertNotNull($visit->server_received_at);
        $this->assertNotNull($visit->receipt_number);

        $receipt = CollectionReceipt::sole();
        $this->assertSame(CollectionReceipt::STATUS_PENDING, $receipt->status);
        $this->assertTrue($receipt->device_recorded_at->equalTo($recorded));
        $this->assertSame(Billing::STATUS_UNPAID, $this->billing->fresh()->status, 'Catatan offline tidak boleh melunasi billing.');
        $this->assertSame(0, Payment::count());

        $item = CollectionSyncItem::sole();
        $this->assertSame(CollectionSyncItem::STATUS_ACCEPTED, $item->status);
        $this->assertSame($visit->id, $item->visit_id);
        $this->assertTrue(AuditLog::where('event', 'collection.sync_accepted')->exists());
        $this->assertNotNull(CollectionSyncState::where('user_id', $this->budi->id)->value('last_sync_at'));

        // Pengesahan tetap lewat mekanisme existing → Payment → billing lunas.
        $this->actingAs($this->admin)->post(route('collection.receipts.approve', $receipt))->assertRedirect();
        $this->assertSame(Billing::STATUS_PAID, $this->billing->fresh()->status);
        $this->assertSame(1, Payment::count());
    }

    public function test_resending_same_uuid_is_idempotent(): void
    {
        $uuid = (string) Str::uuid();
        $first = $this->sync(['client_uuid' => $uuid])->assertCreated()->json('data');

        // Koneksi putus setelah server menerima → perangkat kirim ulang (bahkan dua kali).
        $again = $this->sync(['client_uuid' => $uuid])->assertOk()->assertJsonPath('data.duplicate', true)->json('data');
        $this->sync(['client_uuid' => strtoupper($uuid)])->assertOk()->assertJsonPath('data.duplicate', true);

        $this->assertSame($first['visit_id'], $again['visit_id']);
        $this->assertSame($first['receipt_number'], $again['receipt_number']);
        $this->assertSame(1, CollectionVisit::count());
        $this->assertSame(1, CollectionReceipt::count());
        $this->assertSame(1, CollectionSyncItem::count());
        $this->assertSame(2, AuditLog::where('event', 'collection.sync_duplicate')->count());
    }

    public function test_not_paid_visits_are_idempotent_too(): void
    {
        $uuid = (string) Str::uuid();
        $data = ['client_uuid' => $uuid, 'outcome' => 'not_paid', 'status' => 'not_home', 'amount' => null, 'received_at' => null, 'payment_method' => null];
        $this->sync($data)->assertCreated()->assertJsonPath('data.status', 'accepted');
        $this->sync($data)->assertOk()->assertJsonPath('data.duplicate', true);
        $this->assertSame(1, CollectionVisit::count());
        $this->assertSame('not_home', $this->task->fresh()->last_visit_status);
    }

    public function test_uuid_of_another_collector_is_rejected(): void
    {
        $uuid = (string) Str::uuid();
        $this->sync(['client_uuid' => $uuid])->assertCreated();
        $sari = $this->collector('Sari');
        $this->sync(['client_uuid' => $uuid], $sari)->assertStatus(422)->assertJsonValidationErrors('client_uuid');
        $this->assertSame(1, CollectionVisit::count());
    }

    public function test_partial_payment_and_promise_dates_are_checked_against_device_date(): void
    {
        $this->travelTo(now()->setTime(9, 0));
        $yesterday = now()->subDay();

        // Kemarin offline: bayar sebagian, janji pelunasan kemarin juga (sudah lewat menurut server) → tetap sah.
        $this->sync([
            'recorded_at' => $yesterday->toIso8601String(),
            'amount' => 50000, 'received_at' => $yesterday->toDateString(),
            'reason' => 'Sisanya menyusul', 'promised_date' => $yesterday->toDateString(),
        ])->assertCreated()->assertJsonPath('data.status', 'accepted');

        $visit = CollectionVisit::sole();
        $this->assertSame('partial', $visit->status);
        $this->assertSame($yesterday->toDateString(), $visit->promised_date->toDateString());
        $this->assertSame('KW-'.$yesterday->format('Ymd'), substr($visit->receipt_number, 0, 11));

        // Tanggal terima setelah tanggal pencatatan → tidak valid (data tidak disimpan).
        $this->sync(['recorded_at' => $yesterday->toIso8601String(), 'amount' => 1000, 'reason' => 'x', 'received_at' => today()->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors('received_at');
        // Partial tanpa alasan menurut perangkat ditolak lewat validasi bisnis (bukan konflik).
        $this->assertSame(1, CollectionSyncItem::count());
    }

    public function test_field_receipt_code_from_apk_is_stored_and_validated(): void
    {
        $code = 'KS'.$this->budi->id.'-261129-7QX4';
        $res = $this->sync(['client_receipt_code' => $code])->assertCreated()->assertJsonPath('data.client_receipt_code', $code);

        $visit = CollectionVisit::sole();
        $this->assertSame($code, $visit->client_receipt_code);
        $this->assertStringContainsString($code, CollectionReceipt::sole()->notes);
        $this->actingAs($this->budi)->get(route('collection.kwitansi', $visit))->assertOk()->assertSee($code);
        $this->assertNotNull($res->json('data.receipt_number'));

        // Nomor petugas lain / dipakai ulang / format salah → ditolak (tidak disimpan).
        $this->sync(['client_receipt_code' => 'KS999999-261129-ABCD', 'amount' => 1000, 'reason' => 'x'])->assertStatus(422)->assertJsonValidationErrors('client_receipt_code');
        $this->sync(['client_receipt_code' => $code, 'amount' => 1000, 'reason' => 'x'])->assertStatus(422)->assertJsonValidationErrors('client_receipt_code');
        $this->sync(['client_receipt_code' => 'ngawur', 'amount' => 1000, 'reason' => 'x'])->assertStatus(422)->assertJsonValidationErrors('client_receipt_code');

        // Snapshot membawa info perusahaan & batas offline untuk APK.
        $this->actingAs($this->budi)->getJson(route('collection.app.snapshot'))->assertOk()
            ->assertJsonPath('data.offline_max_hours', 24)
            ->assertJsonStructure(['data' => ['company' => ['name', 'address', 'phone']]]);
    }

    public function test_dates_follow_device_timezone_early_morning_wib(): void
    {
        // Server UTC 28 Nov 18:40 = HP WIB 29 Nov 01:40. Tanggal terima di HP = 29 Nov (tidak diubah petugas).
        $this->travelTo(Carbon::parse('2026-11-28 18:40:00', 'UTC'));

        $this->sync([
            'recorded_at' => '2026-11-29T01:40:00+07:00',
            'received_at' => '2026-11-29',
            'promised_date' => null,
        ])->assertCreated()->assertJsonPath('data.status', 'accepted');

        $visit = CollectionVisit::sole();
        $this->assertSame('2026-11-28 18:40:00', $visit->device_recorded_at->setTimezone('UTC')->format('Y-m-d H:i:s'));

        // Janji bayar "hari ini" menurut HP (29 Nov) juga sah.
        $this->sync([
            'recorded_at' => '2026-11-29T01:45:00+07:00', 'outcome' => 'not_paid', 'status' => 'unable',
            'reason' => 'Gajian', 'promised_date' => '2026-11-29',
        ])->assertCreated()->assertJsonPath('data.status', 'accepted');

        // Tanggal terima setelah tanggal HP tetap ditolak.
        $this->sync(['recorded_at' => '2026-11-29T01:50:00+07:00', 'received_at' => '2026-11-30'])
            ->assertStatus(422)->assertJsonValidationErrors('received_at');
    }

    public function test_device_clock_too_far_ahead_or_too_old_is_rejected_and_small_skew_is_clamped(): void
    {
        $this->sync(['recorded_at' => now()->addHour()->toIso8601String()])->assertStatus(422)->assertJsonValidationErrors('recorded_at');
        $this->sync(['recorded_at' => now()->subDays(90)->toIso8601String()])->assertStatus(422)->assertJsonValidationErrors('recorded_at');
        $this->assertSame(0, CollectionSyncItem::count());

        $this->sync(['recorded_at' => now()->addMinutes(3)->toIso8601String(), 'outcome' => 'not_paid', 'status' => 'visited'])->assertCreated();
        $this->assertTrue(CollectionVisit::sole()->visited_at->lessThanOrEqualTo(now()));
    }

    public function test_billing_paid_through_other_channel_goes_to_conflict_without_changing_anything(): void
    {
        // Saat petugas offline, pelanggan membayar transfer di kantor.
        app(PaymentService::class)->record($this->billing, ['amount' => 150000, 'payment_date' => today()->toDateString(), 'payment_method' => 'cash'], $this->admin->id);
        $before = $this->task->fresh()->last_visit_status;

        Storage::fake('local');
        $photo = UploadedFile::fake()->image('bukti.jpg', 600, 400);
        $this->sync(['proof' => $photo])->assertCreated()
            ->assertJsonPath('data.status', 'conflict')
            ->assertJsonPath('data.conflict_code', 'billing_settled');

        $this->assertSame(0, CollectionVisit::count());
        $this->assertSame(0, CollectionReceipt::count());
        $this->assertSame(1, Payment::count());
        $this->assertSame($before, $this->task->fresh()->last_visit_status);

        $item = CollectionSyncItem::sole();
        $this->assertNotNull($item->proof_path);
        Storage::disk('local')->assertExists($item->proof_path);
        $this->assertTrue(AuditLog::where('event', 'collection.sync_conflict')->exists());

        // Admin melihat & memeriksa (catatan wajib); petugas tidak boleh.
        $this->actingAs($this->admin)->get(route('collection.sync.index'))->assertOk()->assertSee('Tagihan sudah lunas')->assertSee('Budi');
        $this->actingAs($this->admin)->get(route('collection.sync.proof', $item))->assertOk();
        $this->actingAs($this->budi)->post(route('collection.sync.resolve', $item), ['resolution' => 'handled', 'resolution_note' => 'x'])->assertForbidden();
        $this->actingAs($this->admin)->post(route('collection.sync.resolve', $item), ['resolution' => 'handled'])->assertSessionHasErrors('resolution_note');
        $this->actingAs($this->admin)->post(route('collection.sync.resolve', $item), ['resolution' => 'handled', 'resolution_note' => 'Uang dikembalikan ke pelanggan'])
            ->assertSessionHas('success');
        $this->assertNotNull($item->fresh()->resolved_at);
        $this->assertTrue(AuditLog::where('event', 'collection.sync_conflict_resolved')->exists());
        $this->actingAs($this->admin)->post(route('collection.sync.resolve', $item), ['resolution' => 'dismissed', 'resolution_note' => 'lagi'])
            ->assertSessionHas('error');

        // Petugas melihat hasil pemeriksaan lewat status item.
        $this->actingAs($this->budi)->postJson(route('collection.app.items'), ['uuids' => [$item->client_uuid, (string) Str::uuid()]])
            ->assertOk()
            ->assertJsonPath('data.'.$item->client_uuid.'.resolution', 'handled')
            ->assertJsonFragment(['status' => 'unknown']);
    }

    public function test_amount_above_latest_outstanding_goes_to_conflict(): void
    {
        app(PaymentService::class)->record($this->billing, ['amount' => 100000, 'payment_date' => today()->toDateString(), 'payment_method' => 'cash'], $this->admin->id);

        $this->sync(['amount' => 150000])->assertCreated()
            ->assertJsonPath('data.status', 'conflict')
            ->assertJsonPath('data.conflict_code', 'amount_exceeds_outstanding');
        $this->assertSame(0, CollectionReceipt::count());

        // Nominal ≤ sisa terbaru tetap diterima; perangkat menganggap lunas → alasan otomatis.
        $this->sync(['amount' => 40000])->assertCreated()->assertJsonPath('data.status', 'accepted');
        $visit = CollectionVisit::sole();
        $this->assertSame('partial', $visit->status);
        $this->assertStringContainsString('Dicatat offline', $visit->reason);
    }

    public function test_offline_payments_from_two_devices_cannot_exceed_outstanding(): void
    {
        $this->sync(['amount' => 150000])->assertJsonPath('data.status', 'accepted');
        // Kiriman kedua (UUID berbeda, mis. dicatat dua kali) → konflik, bukan setoran ganda.
        $this->sync(['amount' => 150000])->assertJsonPath('data.status', 'conflict')->assertJsonPath('data.conflict_code', 'billing_settled');
        $this->assertSame(1, CollectionReceipt::count());
    }

    public function test_assignment_moved_or_collector_deactivated_while_offline_goes_to_conflict(): void
    {
        $sari = $this->collector('Sari');
        $this->assignments()->move($this->task, $sari->id, 'Pindah', $this->admin);

        $this->sync(['outcome' => 'not_paid', 'status' => 'unable', 'reason' => 'Gajian tanggal 5', 'amount' => null])
            ->assertCreated()->assertJsonPath('data.conflict_code', 'assignment_moved');
        $this->sync()->assertCreated()->assertJsonPath('data.conflict_code', 'assignment_moved');
        $this->assertSame(0, CollectionVisit::count());

        // Dinonaktifkan saat HP-nya masih menyimpan setoran (uang sudah di tangan petugas).
        Collector::where('user_id', $this->budi->id)->update(['is_active' => false]);
        $this->sync([], $this->budi->fresh())->assertCreated()->assertJsonPath('data.conflict_code', 'collector_inactive');
        $this->assertSame(3, CollectionSyncItem::openConflicts()->count());
    }

    public function test_offline_photo_is_attached_to_pending_receipt(): void
    {
        Storage::fake('local');
        $this->sync(['proof' => UploadedFile::fake()->image('bukti.jpg', 800, 600)])->assertCreated()->assertJsonPath('data.status', 'accepted');
        $receipt = CollectionReceipt::sole();
        $this->assertNotNull($receipt->proof_path);
        Storage::disk('local')->assertExists($receipt->proof_path);
        $this->assertNull(CollectionSyncItem::sole()->proof_path, 'Item diterima: foto disimpan di setoran, bukan di log sync.');
    }

    public function test_older_offline_visit_does_not_override_newer_visit_status(): void
    {
        $this->actingAs($this->budi)->post(route('collection.my.report', $this->task), ['outcome' => 'not_paid', 'status' => 'extension', 'reason' => 'Minta minggu depan']);
        $this->sync(['recorded_at' => now()->subDay()->toIso8601String(), 'outcome' => 'not_paid', 'status' => 'not_home'])->assertCreated();
        $this->assertSame('extension', $this->task->fresh()->last_visit_status);
        $this->assertSame(2, CollectionVisit::count());
    }

    public function test_heartbeat_and_admin_status_board(): void
    {
        $this->actingAs($this->budi)->postJson(route('collection.app.heartbeat'), [
            'pending_count' => 3, 'failed_count' => 1, 'last_success_at' => now()->subMinutes(5)->toIso8601String(), 'app_version' => '1.0.0',
        ])->assertOk()->assertJsonPath('data.open_conflicts', 0);

        $state = CollectionSyncState::where('user_id', $this->budi->id)->sole();
        $this->assertSame(3, $state->pending_count);
        $this->assertSame(1, $state->failed_count);
        $this->assertNotNull($state->last_success_at);

        $this->actingAs($this->admin)->get(route('collection.sync.index'))->assertOk()->assertSee('Budi');
        $this->actingAs($this->budi)->get(route('collection.sync.index'))->assertForbidden();
    }

    public function test_device_mode_is_reported_and_unsafe_storage_is_flagged_for_admin(): void
    {
        // Tab browser tanpa penyimpanan permanen (mis. mode Penyamaran).
        $this->actingAs($this->budi)->postJson(route('collection.app.heartbeat'), ['display_mode' => 'browser', 'storage_persisted' => false])->assertOk();
        $state = CollectionSyncState::where('user_id', $this->budi->id)->sole();
        $this->assertSame('browser', $state->display_mode);
        $this->assertFalse($state->storage_persisted);
        $this->actingAs($this->admin)->get(route('collection.sync.index'))->assertSee('penyimpanan tidak permanen');

        // Setelah dipasang sebagai aplikasi.
        $this->actingAs($this->budi)->postJson(route('collection.app.heartbeat'), ['display_mode' => 'standalone', 'storage_persisted' => true])->assertOk();
        $this->actingAs($this->admin)->get(route('collection.sync.index'))->assertSee('Aplikasi terpasang')->assertDontSee('penyimpanan tidak permanen');

        $this->actingAs($this->budi)->postJson(route('collection.app.heartbeat'), ['display_mode' => 'incognito'])->assertStatus(422);
    }

    public function test_pwa_shell_service_worker_and_manifest(): void
    {
        $this->app['auth']->forgetGuards(); // setUp login sebagai admin
        $this->get(route('collection.app'))->assertRedirect(route('login'));
        $this->actingAs($this->budi)->get(route('collection.app'))->assertOk()
            ->assertSee('data-url-sync', false)->assertSee('manifest.webmanifest', false)->assertSee('dexie.min.js', false);
        $this->actingAs($this->admin)->get(route('collection.app'))->assertForbidden();

        // Tanpa login (tidak berisi data).
        $sw = $this->get(route('collection.app.sw'))->assertOk()->assertHeader('Service-Worker-Allowed', '/kolektif/app');
        $this->assertStringContainsString('application/javascript', $sw->headers->get('Content-Type'));
        $this->assertStringNotContainsString('__VERSION__', $sw->getContent());
        $this->assertStringContainsString('/assets/js/kolektif/app.js?v=', $sw->getContent());
        $this->get(route('collection.app.manifest'))->assertOk()->assertJsonPath('start_url', '/kolektif/app')->assertJsonPath('display', 'standalone');

        $this->actingAs($this->budi)->getJson(route('collection.app.session'))->assertOk()->assertJsonPath('data.user.id', $this->budi->id);
        foreach (OfflineAppController::ASSETS as $asset) {
            $this->assertFileExists(public_path($asset));
        }
    }

    public function test_api_v1_offline_endpoints_with_gudang_token(): void
    {
        config(['services.gudang.url' => 'http://gudang.test']);
        $users = ['token-budi' => $this->budi, 'token-admin' => $this->admin];
        Http::fake(['http://gudang.test/api/auth/me' => function ($request) use ($users) {
            $user = $users[str_replace('Bearer ', '', $request->header('Authorization')[0] ?? '')] ?? null;

            return Http::response(['data' => ['id' => $user->master_user_id, 'status' => 'aktif', 'role' => $user->role]]);
        }]);

        $this->withToken('token-budi')->getJson('/api/v1/collection/my/offline/snapshot')->assertOk()->assertJsonCount(1, 'data.tasks');
        $uuid = (string) Str::uuid();
        $payload = ['client_uuid' => $uuid, 'assignment_id' => $this->task->id, 'recorded_at' => now()->toIso8601String(), 'outcome' => 'paid', 'amount' => 200000, 'received_at' => today()->toDateString(), 'payment_method' => 'cash'];
        $this->withToken('token-budi')->postJson('/api/v1/collection/my/offline/sync', $payload)->assertCreated()->assertJsonPath('data.conflict_code', 'amount_exceeds_outstanding');
        $this->withToken('token-budi')->postJson('/api/v1/collection/my/offline/sync', $payload)->assertOk()->assertJsonPath('data.duplicate', true);
        $this->withToken('token-budi')->postJson('/api/v1/collection/my/offline/items', ['uuids' => [$uuid]])->assertOk()->assertJsonPath("data.$uuid.status", 'conflict');
        $this->withToken('token-budi')->postJson('/api/v1/collection/my/offline/heartbeat', ['pending_count' => 0])->assertOk();

        $this->withToken('token-budi')->getJson('/api/v1/collection/sync/conflicts')->assertForbidden();
        $this->withToken('token-admin')->getJson('/api/v1/collection/sync/status')->assertOk()->assertJsonPath('data.0.name', 'Budi')->assertJsonPath('data.0.open_conflicts', 1);
        $id = $this->withToken('token-admin')->getJson('/api/v1/collection/sync/conflicts')->assertOk()->assertJsonCount(1, 'data')->json('data.0.id');
        $this->withToken('token-admin')->postJson("/api/v1/collection/sync/conflicts/{$id}/resolve", ['resolution' => 'dismissed', 'resolution_note' => 'Salah ketik nominal'])
            ->assertOk()->assertJsonPath('data.resolution', 'dismissed');
        $this->withToken('token-admin')->getJson('/api/v1/collection/sync/conflicts')->assertJsonCount(0, 'data');
    }
}
