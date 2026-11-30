<?php

/**
 * Generator matriks permission: docs/permissions/PERMISSIONS.md.
 *
 * Sumber: App\Support\Permissions (daftar resmi, default role, aturan relasi, paket),
 * isi role AKTUAL di database (spatie), dan route yang memakai middleware `perm:`.
 *
 *     php docs/tools/gen_permissions.php
 */

use App\Support\Permissions;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$root = realpath(__DIR__.'/../..');

// Route yang memakai tiap permission.
$routesBy = [];
foreach (Route::getRoutes() as $route) {
    foreach ($route->gatherMiddleware() as $mw) {
        if (is_string($mw) && str_starts_with($mw, 'perm:')) {
            foreach (explode(',', substr($mw, 5)) as $perm) {
                $routesBy[$perm][] = implode('|', array_diff($route->methods(), ['HEAD'])).' /'.ltrim($route->uri(), '/');
            }
        }
    }
}

$roles = Role::with('permissions')->where('guard_name', 'web')->orderBy('id')->get();
$roleNames = $roles->pluck('name')->all();
$actual = $roles->mapWithKeys(fn ($r) => [$r->name => $r->name === Permissions::SUPERADMIN ? Permissions::all() : $r->permissions->pluck('name')->all()]);

$out = [];
$out[] = '# Matriks Role & Permission (dibuat otomatis)';
$out[] = '';
$out[] = '> **Jangan edit manual.** Dibuat oleh `php docs/tools/gen_permissions.php` pada '.now()->format('Y-m-d H:i').' dari `App\\Support\\Permissions`, isi role di database `'.config('database.connections.'.config('database.default').'.database').'`, dan middleware `perm:` di route.';
$out[] = '> Penjelasan konsep (siapa boleh apa, PIC vs admin, aturan relasi): [README.md](README.md).';
$out[] = '';
$out[] = 'Total **'.count(Permissions::all()).' permission** dalam '.count(Permissions::GROUPS).' grup. Role di database: '.implode(', ', array_map(fn ($r) => '`'.$r.'`', $roleNames)).'.';
$out[] = '';
$out[] = 'Legenda: ✓ = dimiliki role saat ini (database). `D` = default bawaan untuk role sistem (`Permissions::DEFAULTS`). Superadmin juga lolos semua pengecekan lewat `Gate::before` (user dengan role Gudang `superadmin` atau role Billing `superadmin`).';
$out[] = '';

foreach (Permissions::GROUPS as $key => $group) {
    $out[] = '## '.$group['label'];
    $out[] = '';
    $out[] = '| Permission | Arti | '.implode(' | ', $roleNames).' | Dipakai di route |';
    $out[] = '|---|---|'.str_repeat('---|', count($roleNames)).'---|';
    foreach ($group['permissions'] as $perm => $label) {
        $cells = [];
        foreach ($roleNames as $role) {
            $has = in_array($perm, $actual[$role] ?? [], true);
            $default = in_array($perm, Permissions::defaultsFor($role), true) && in_array($role, Permissions::SYSTEM_ROLES, true);
            $cells[] = trim(($has ? '✓' : '').($default && $role !== Permissions::SUPERADMIN ? ' D' : ''));
        }
        $routes = $routesBy[$perm] ?? [];
        $routeText = $routes ? count($routes).' route' : '⚠️ tidak dipakai di route (dicek di controller/view)';
        $out[] = '| `'.$perm.'` | '.str_replace('|', '\\|', $label).' | '.implode(' | ', $cells).' | '.$routeText.' |';
    }
    $out[] = '';
}

$out[] = '## Ketergantungan (`Permissions::REQUIRES`)';
$out[] = '';
$out[] = '| Permission | Membutuhkan |';
$out[] = '|---|---|';
foreach (Permissions::REQUIRES as $perm => $needs) {
    $out[] = '| `'.$perm.'` | `'.implode('`, `', $needs).'` |';
}
$out[] = '';
$out[] = '## Larangan kombinasi';
$out[] = '';
$out[] = 'Permission **petugas kolektif** (`'.implode('`, `', Permissions::FIELD_COLLECTOR).'`) tidak boleh berada dalam satu role, atau gabungan role satu user, bersama permission **pembayaran langsung / pengesahan** (`'.implode('`, `', Permissions::PAYMENT_AUTHORITY).'`). Divalidasi di `AccessControlService` dan `CollectorService::ineligibleReason()`.';
$out[] = '';
$out[] = '## Paket permission (`Permissions::PACKAGES`)';
$out[] = '';
$out[] = '| Paket | Untuk | Permission |';
$out[] = '|---|---|---|';
foreach (Permissions::PACKAGES as $pkg) {
    $out[] = '| '.$pkg['label'].' | '.$pkg['description'].' | `'.implode('`, `', $pkg['permissions']).'` |';
}
$out[] = '';
$out[] = '## Permission API key (`X-API-Key`)';
$out[] = '';
$out[] = 'Default hanya baca: semua `*.view` kecuali `audit.view`. Bisa diganti lewat env `BILLING_API_PERMISSIONS` (daftar dipisah koma). Saat ini: `'.implode('`, `', Permissions::apiKeyPermissions()).'`.';
$out[] = '';

$unused = array_values(array_filter(Permissions::all(), fn ($p) => empty($routesBy[$p])));
$unknownInRoutes = array_values(array_diff(array_keys($routesBy), Permissions::all()));
$out[] = '## Pemeriksaan konsistensi';
$out[] = '';
$out[] = '- Permission tanpa route `perm:` (dipakai via `@can`, `can()`, atau tidak dipakai): '.($unused ? '`'.implode('`, `', $unused).'`' : 'tidak ada').'.';
$out[] = '- Middleware `perm:` yang memakai nama di luar daftar resmi: '.($unknownInRoutes ? '⚠️ `'.implode('`, `', $unknownInRoutes).'`' : 'tidak ada').'.';
$out[] = '';

@mkdir($root.'/docs/permissions', 0777, true);
file_put_contents($root.'/docs/permissions/PERMISSIONS.md', implode("\n", $out));
echo 'PERMISSIONS.md ditulis: '.count(Permissions::all()).' permission, '.count($roleNames).' role. Tanpa route: '.implode(', ', $unused).PHP_EOL;
