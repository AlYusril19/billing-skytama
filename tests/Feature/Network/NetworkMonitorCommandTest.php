<?php

namespace Tests\Feature\Network;

use App\Console\Commands\NetworkMonitor;
use App\Models\NetworkRouter;
use App\Models\NetworkSyncLog;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;

/** network:monitor: koneksi API tetap agar router tidak mencatat login setiap 2 menit. */
class NetworkMonitorCommandTest extends NetworkTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake(syncWithCarbon: true);
    }

    public function test_tidak_ada_putaran_terbuang_walau_jadwal_berpecahan_detik(): void
    {
        $router = $this->makeRouter();
        // Mulai di pecahan detik akhir: dulu tidur dibulatkan ke bawah lalu bangun sebelum jadwal.
        $this->travelTo(now()->startOfSecond()->addMilliseconds(900));
        // Membaca router makan waktu sehingga detik berganti sebelum pemantau tidur.
        $this->fake->beforeRun = fn () => $this->travel(700)->milliseconds();

        $this->artisan('network:monitor', ['--iterations' => 6, '--sync' => 3600])->assertSuccessful();

        $this->assertSame(6, collect($this->fake->calls)->where('router', $router->id)->where('command', '/system/identity/print')->count());
    }

    public function test_one_login_per_router_for_many_health_checks_and_syncs(): void
    {
        $a = $this->makeRouter();
        $b = $this->makeRouter();
        $service = $this->mappedService($a, 'ani', online: false);
        $this->fake->logins = [];

        // 16 putaran ≈ 30 menit: 15 health check (tiap 2 menit) + 2 sync (menit 0 & 15, satu putaran sendiri).
        $this->artisan('network:monitor', ['--iterations' => 16])->assertSuccessful();

        $this->assertSame([$a->id => 1, $b->id => 1], $this->fake->logins, 'login sekali per router');
        $this->assertSame(15, collect($this->fake->calls)->where('router', $a->id)->where('command', '/system/identity/print')->count());
        $this->assertSame(2, NetworkSyncLog::where('network_router_id', $a->id)->where('type', 'sync')->count());
        $this->assertSame(NetworkRouter::STATUS_ONLINE, $a->fresh()->last_status);
        $this->assertNotNull(Cache::get(NetworkMonitor::HEARTBEAT_KEY));

        // Klien PPPoE tersambung di tengah jalan tetap terbaca lewat koneksi yang sama.
        $this->fake->connect($a, 'ani');
        $this->artisan('network:monitor', ['--iterations' => 1])->assertSuccessful();
        $this->assertTrue($service->connection->fresh()->ppp_online);
        $this->assertSame([], $this->fake->writes(), 'hanya membaca router');
    }

    public function test_reconnects_after_router_failure_and_after_credentials_change(): void
    {
        $router = $this->makeRouter();
        $this->fake->down[$router->id] = 'timeout';
        $this->artisan('network:monitor', ['--iterations' => 2])->assertSuccessful();
        $this->assertSame(NetworkRouter::STATUS_OFFLINE, $router->fresh()->last_status);

        unset($this->fake->down[$router->id]);
        $this->fake->logins = [];
        $this->artisan('network:monitor', ['--iterations' => 3])->assertSuccessful();
        $this->assertSame([$router->id => 1], $this->fake->logins, 'login ulang sekali setelah router hidup');
        $this->assertSame(NetworkRouter::STATUS_ONLINE, $router->fresh()->last_status);
    }

    public function test_router_edit_forces_new_login(): void
    {
        $router = $this->makeRouter();
        $this->fake->logins = [];

        // Ubah password router di tengah putaran: koneksi lama ditutup, login ulang dengan data baru.
        $this->artisan('network:monitor', ['--iterations' => 2])->assertSuccessful();
        $this->assertSame([$router->id => 1], $this->fake->logins);

        Sleep::whenFakingSleep(function () use ($router) {
            static $done = false;
            if (! $done) {
                $done = true;
                $router->fresh()->update(['password' => 'Password-Baru-1!']);
            }
        });
        $this->artisan('network:monitor', ['--iterations' => 3])->assertSuccessful();
        $this->assertSame([$router->id => 3], $this->fake->logins);
    }

    public function test_schedule_uses_persistent_monitor_by_default(): void
    {
        $commands = collect(app(Schedule::class)->events())->map(fn ($e) => (string) $e->command);

        $this->assertTrue($commands->contains(fn ($c) => str_contains($c, 'network:monitor')));
        $this->assertFalse($commands->contains(fn ($c) => str_contains($c, 'network:health')));
        $this->assertFalse($commands->contains(fn ($c) => str_contains($c, 'network:sync')));
    }
}
