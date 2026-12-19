<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\System\ServerHealthService;
use App\Support\Permissions;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ServerHealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_superadmin_can_open_server_health(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->withBillingRole(Permissions::ADMIN)->create();

        $this->actingAs($admin)->get(route('system.server-health'))->assertForbidden();
        $this->actingAs($admin)->get(route('billings.dashboard'))->assertDontSee('Kesehatan Server');

        $super = User::factory()->create();
        $this->actingAs($super)->get(route('system.server-health'))->assertOk()
            ->assertSee('Kesehatan Server')->assertSee('ext-mbstring')->assertSee('ext-zip')
            ->assertSee('Scheduler')->assertSee('belum pernah berjalan')
            ->assertDontSee((string) config('app.key'));
    }

    public function test_scheduler_heartbeat_marks_scheduler_ok_and_secrets_never_shown(): void
    {
        config(['services.whatsapp.driver' => 'fonnte', 'services.whatsapp.fonnte_token' => 'rahasia-fonnte-123']);
        Cache::forever(ServerHealthService::HEARTBEAT_KEY, now()->subMinute()->toIso8601String());

        $groups = app(ServerHealthService::class)->groups();
        $items = collect($groups)->pluck('items')->flatten(1)->keyBy('label');

        $this->assertSame('ok', $items['Scheduler (php artisan schedule:run tiap menit)']['status']);
        $this->assertSame('ok', $items['WhatsApp']['status']);
        $this->assertStringNotContainsString('rahasia', json_encode($groups));

        $this->travel(10)->minutes();
        $items = collect(app(ServerHealthService::class)->groups())->pluck('items')->flatten(1)->keyBy('label');
        $this->assertSame('fail', $items['Scheduler (php artisan schedule:run tiap menit)']['status']);
    }

    public function test_panduan_server_popup_dan_arahan_scheduler_hanya_saat_belum_jalan(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $super = User::factory()->create();

        $this->actingAs($super)->get(route('system.server-health'))->assertOk()
            ->assertSee('modalPanduanServer', false)->assertSee('Letak direktori')->assertSee(public_path())
            ->assertSee('data-arahan-scheduler', false)->assertSee('Scheduler belum berjalan')
            ->assertDontSee((string) config('app.key'))->assertDontSee((string) config('database.connections.'.config('database.default').'.password') ?: 'tanpa-password-xyz');

        Cache::forever(ServerHealthService::HEARTBEAT_KEY, now()->toIso8601String());
        $this->actingAs($super)->get(route('system.server-health'))->assertOk()
            ->assertDontSee('data-arahan-scheduler', false)->assertSee('Scheduler berjalan normal');

        $skrip = $this->actingAs($super)->get(route('system.server-health.skrip-scheduler'))->assertOk();
        $this->assertStringStartsWith('#!/usr/bin/env bash', $skrip->getContent());
        $this->assertStringContainsString('schedule:run', $skrip->getContent());
        $this->assertStringContainsString('awk -v f="$PENANDA"', $skrip->getContent(), 'hanya baris web ini yang diganti');
        $this->assertStringNotContainsString("grep -v 'schedule:run'", $skrip->getContent(), 'dulu menghapus scheduler web lain');
        $this->assertStringContainsString('schedule:clear-cache', $skrip->getContent(), 'kunci tugas dibersihkan saat reboot');

        $admin = User::factory()->withBillingRole(Permissions::ADMIN)->create();
        $this->actingAs($admin)->get(route('system.server-health.skrip-scheduler'))->assertForbidden();
    }
}
