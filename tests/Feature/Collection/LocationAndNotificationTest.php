<?php

namespace Tests\Feature\Collection;

use App\Models\AuditLog;
use App\Models\CollectionAssignment;
use App\Models\CollectionDutySession;
use App\Models\CollectionLocation;
use App\Models\CollectionVisit;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\Permissions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Notifikasi penugasan ke HP petugas, sesi bertugas, lokasi berkala, geotag, Peta Petugas. */
class LocationAndNotificationTest extends CollectionTestCase
{
    private User $budi;

    /** @var array<string, User> */
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Siang hari: "30 menit lalu" tidak boleh jatuh ke hari kemarin.
        $this->travelTo(today()->setTime(12, 0));
        $this->budi = $this->collector('Budi');
        config(['services.gudang.url' => 'http://gudang.test']);
        Http::fake(['http://gudang.test/api/auth/me' => function ($request) {
            $user = $this->tokens[str_replace('Bearer ', '', $request->header('Authorization')[0] ?? '')] ?? null;

            return $user
                ? Http::response(['data' => ['id' => $user->master_user_id, 'status' => 'aktif', 'role' => $user->role]])
                : Http::response(['message' => 'Unauthenticated'], 401);
        }]);
    }

    private function api(User $user)
    {
        $token = 'tok-'.$user->id;
        $this->tokens[$token] = $user;

        return $this->withToken($token);
    }

    public function test_assigning_customers_notifies_collector_phone_once_per_action(): void
    {
        $a = $this->customerIn('Kalikatir', ['name' => 'Agus']);
        $b = $this->customerIn('Kalikatir', ['name' => 'Sri']);
        $this->generateBillings($this->nov);

        $this->assignments()->assign($this->nov, [$a->id, $b->id], $this->budi->id, 'Tolong hari ini', $this->admin);

        $n = UserNotification::where('user_id', $this->budi->id)->sole();
        $this->assertSame('collection.assigned', $n->type);
        $this->assertSame('2 pelanggan baru ditugaskan', $n->title);
        $this->assertStringContainsString('Agus', $n->body);
        $this->assertStringContainsString('Tolong hari ini', $n->body);

        // Petugas lama mendapat pemberitahuan pelanggannya dipindahkan.
        $sari = $this->collector('Sari');
        $this->assignments()->move(CollectionAssignment::active()->where('customer_id', $a->id)->sole(), $sari->id, null, $this->admin);
        $this->assertSame('Tugas baru: Agus', UserNotification::where('user_id', $sari->id)->sole()->title);
        $this->assertSame('1 pelanggan dipindahkan dari tugas Anda', UserNotification::where('user_id', $this->budi->id)->latest('id')->first()->title);

        // HP mengambil notifikasi yang belum dibaca, lalu menandainya terbaca.
        $res = $this->api($this->budi)->getJson('/api/v1/mobile/notifications?after_id=0')->assertOk()->assertJsonCount(2, 'data');
        $ids = collect($res->json('data'))->pluck('id')->all();
        $this->api($this->budi)->getJson('/api/v1/mobile/notifications?after_id='.max($ids))->assertJsonCount(0, 'data');
        $this->api($this->budi)->postJson('/api/v1/mobile/notifications/read', ['ids' => $ids])->assertOk()->assertJsonPath('data.marked', 2);
        $this->api($this->budi)->getJson('/api/v1/mobile/notifications?after_id=0')->assertJsonCount(0, 'data');
        // Tidak bisa menandai notifikasi user lain.
        $this->api($sari)->postJson('/api/v1/mobile/notifications/read', ['ids' => $ids])->assertJsonPath('data.marked', 0);
    }

    public function test_village_pic_and_generated_list_notify_collector(): void
    {
        $this->customerIn('Kalikatir');
        $this->assignments()->setVillagePic(['Kalikatir'], $this->budi->id, null, $this->admin);
        $this->assertSame('collection.village_pic', UserNotification::where('user_id', $this->budi->id)->sole()->type);

        $this->generateBillings($this->nov);
        $this->assignments()->generate($this->nov, $this->admin);
        $this->assertTrue(UserNotification::where('user_id', $this->budi->id)->where('title', '1 pelanggan ditugaskan (periode '.$this->nov->code.')')->exists());
    }

    public function test_duty_session_and_location_points_are_idempotent_and_limited_to_duty(): void
    {
        $session = (string) Str::uuid();
        $start = now()->subHour();
        $this->api($this->budi)->postJson('/api/v1/collection/my/duty/start', ['client_uuid' => $session, 'started_at' => $start->toIso8601String()])
            ->assertCreated();
        $this->api($this->budi)->postJson('/api/v1/collection/my/duty/start', ['client_uuid' => $session, 'started_at' => $start->toIso8601String()])
            ->assertCreated();
        $this->assertSame(1, CollectionDutySession::count());
        $this->assertTrue(AuditLog::where('event', 'collection.duty_started')->exists());

        $point = fn (string $uuid, $at) => ['client_uuid' => $uuid, 'session_uuid' => $session, 'latitude' => -7.6123456, 'longitude' => 111.9012345, 'accuracy' => 12, 'recorded_at' => $at->toIso8601String()];
        $p1 = (string) Str::uuid();
        $points = [$point($p1, now()->subMinutes(50)), $point((string) Str::uuid(), now()->subMinutes(40)), $point((string) Str::uuid(), now()->subHours(3))];

        $this->api($this->budi)->postJson('/api/v1/collection/my/locations', ['points' => $points])->assertOk()
            ->assertJsonPath('data.stored', 2)->assertJsonPath('data.rejected', 1);
        // Kirim ulang (sinyal putus) → tidak dobel.
        $this->api($this->budi)->postJson('/api/v1/collection/my/locations', ['points' => [$point($p1, now()->subMinutes(50))]])
            ->assertJsonPath('data.stored', 0)->assertJsonPath('data.duplicate', 1);
        $this->assertSame(2, CollectionLocation::count());

        $this->api($this->budi)->postJson('/api/v1/collection/my/duty/end', ['client_uuid' => $session, 'ended_at' => now()->toIso8601String()])
            ->assertOk()->assertJsonPath('data.end_reason', 'manual');
        // Setelah selesai bertugas, titik baru di luar sesi tidak disimpan.
        $this->api($this->budi)->postJson('/api/v1/collection/my/locations', ['points' => [$point((string) Str::uuid(), now()->addMinutes(5))]])
            ->assertJsonPath('data.rejected', 1);

        // Sesi petugas lain tidak bisa dipakai; bukan petugas → 403.
        $sari = $this->collector('Sari');
        $this->api($sari)->postJson('/api/v1/collection/my/duty/end', ['client_uuid' => $session, 'ended_at' => now()->toIso8601String()])
            ->assertStatus(422);
        $this->api($this->admin)->postJson('/api/v1/collection/my/duty/start', ['client_uuid' => (string) Str::uuid(), 'started_at' => now()->toIso8601String()])
            ->assertForbidden();
    }

    public function test_offline_visit_carries_geotag(): void
    {
        $customer = $this->customerIn('Kalikatir');
        $this->generateBillings($this->nov);
        $this->assignments()->assign($this->nov, [$customer->id], $this->budi->id, null, $this->admin);
        $task = CollectionAssignment::active()->sole();

        $this->actingAs($this->budi)->postJson(route('collection.app.sync'), [
            'client_uuid' => (string) Str::uuid(), 'assignment_id' => $task->id, 'recorded_at' => now()->toIso8601String(),
            'outcome' => 'not_paid', 'status' => 'not_home',
            'latitude' => -7.6111111, 'longitude' => 111.9222222, 'location_accuracy' => 8, 'location_at' => now()->toIso8601String(),
        ])->assertCreated()->assertJsonPath('data.status', 'accepted');

        $visit = CollectionVisit::sole();
        $this->assertEqualsWithDelta(-7.6111111, $visit->latitude, 0.0000001);
        $this->assertEqualsWithDelta(111.9222222, $visit->longitude, 0.0000001);
        $this->assertSame(8, $visit->location_accuracy);

        // Koordinat tidak valid ditolak.
        $this->actingAs($this->budi)->postJson(route('collection.app.sync'), [
            'client_uuid' => (string) Str::uuid(), 'assignment_id' => $task->id, 'recorded_at' => now()->toIso8601String(),
            'outcome' => 'not_paid', 'status' => 'not_home', 'latitude' => 120, 'longitude' => 10,
        ])->assertStatus(422)->assertJsonValidationErrors('latitude');
    }

    public function test_location_map_requires_permission_and_is_audited(): void
    {
        $session = CollectionDutySession::create(['client_uuid' => (string) Str::uuid(), 'user_id' => $this->budi->id, 'started_at' => now()->subHour()]);
        CollectionLocation::create(['client_uuid' => (string) Str::uuid(), 'user_id' => $this->budi->id, 'duty_session_id' => $session->id,
            'latitude' => -7.6, 'longitude' => 111.9, 'accuracy' => 10, 'recorded_at' => now()->subMinutes(5), 'received_at' => now()]);

        $this->assertTrue($this->admin->can('collection.location'));
        $this->actingAs($this->admin)->get(route('collection.locations.index'))->assertOk()->assertSee('Peta Petugas');
        $this->actingAs($this->admin)->getJson(route('collection.locations.data'))->assertOk()
            ->assertJsonPath('data.collectors.0.name', 'Budi')
            ->assertJsonPath('data.collectors.0.on_duty', true)
            ->assertJsonCount(1, 'data.collectors.0.trail');
        $this->assertSame(1, AuditLog::where('event', 'collection.location_viewed')->count());
        // Penyegaran otomatis tidak diaudit ulang.
        $this->actingAs($this->admin)->getJson(route('collection.locations.data', ['refresh' => 1]))->assertOk();
        $this->assertSame(1, AuditLog::where('event', 'collection.location_viewed')->count());

        // Operator & petugas tidak punya izin melihat lokasi.
        $operator = User::factory()->withBillingRole(Permissions::OPERATOR)->create();
        $this->actingAs($operator)->get(route('collection.locations.index'))->assertForbidden();
        $this->actingAs($this->budi)->getJson(route('collection.locations.data'))->assertForbidden();
        $this->api($this->admin)->getJson('/api/v1/collection/locations')->assertOk();
        $this->api($operator)->getJson('/api/v1/collection/locations')->assertForbidden();
    }

    public function test_old_location_points_are_purged_but_visit_geotag_kept(): void
    {
        $session = CollectionDutySession::create(['client_uuid' => (string) Str::uuid(), 'user_id' => $this->budi->id,
            'started_at' => now()->subDays(100), 'ended_at' => now()->subDays(100)->addHours(8)]);
        CollectionLocation::create(['client_uuid' => (string) Str::uuid(), 'user_id' => $this->budi->id, 'duty_session_id' => $session->id,
            'latitude' => -7.6, 'longitude' => 111.9, 'recorded_at' => now()->subDays(100), 'received_at' => now()->subDays(100)]);
        CollectionLocation::create(['client_uuid' => (string) Str::uuid(), 'user_id' => $this->budi->id, 'duty_session_id' => null,
            'latitude' => -7.6, 'longitude' => 111.9, 'recorded_at' => now()->subDays(10), 'received_at' => now()->subDays(10)]);

        $this->artisan('collection:purge-locations')->assertSuccessful();
        $this->assertSame(1, CollectionLocation::count());
        $this->assertSame(0, CollectionDutySession::count());
    }
}
