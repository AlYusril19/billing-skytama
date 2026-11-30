<?php

namespace Tests\Feature\Landing;

use App\Models\ServiceCatalog;
use App\Models\ServicePackage;
use App\Models\User;
use App\Services\PublicCatalog\PublicCatalogService;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Landing\Models\PackageDisplay;
use Tests\TestCase;

/**
 * Dasar test Phase 13 (modul landing/). Situs publik di prefix /site
 * (LANDING_DOMAIN kosong di test).
 */
abstract class LandingTestCase extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ConfigurationSeeder::class);
        Cache::flush();
    }

    protected function admin(): User
    {
        return User::factory()->withBillingRole('admin')->create();
    }

    protected function operator(): User
    {
        return User::factory()->withBillingRole('operator')->create();
    }

    /** Paket Billing (+ opsional tampilan landing). */
    protected function package(int $speed = 20, int $price = 150000, ?string $displayStatus = PackageDisplay::STATUS_ACTIVE, bool $billingActive = true): ServicePackage
    {
        $this->seq++;
        $catalog = ServiceCatalog::firstOrCreate(['code' => 'CATL'], ['name' => 'Internet Broadband', 'is_active' => true]);

        $package = ServicePackage::create([
            'service_catalog_id' => $catalog->id,
            'package_code' => 'PKGL'.$this->seq,
            'name' => "Paket {$speed} Mbps",
            'download_speed' => $speed,
            'upload_speed' => $speed,
            'monthly_price' => $price,
            'installation_fee' => 0,
            'is_active' => $billingActive,
        ]);

        if ($displayStatus !== null) {
            PackageDisplay::create([
                'service_package_id' => $package->id,
                'status' => $displayStatus,
                'slug' => 'paket-'.$speed.'-mbps-'.$this->seq,
                'highlights' => ['Unlimited', 'Support 24/7'],
            ]);
        }

        PublicCatalogService::forget();

        return $package;
    }

    /** PNG 1×1 asli (tanpa GD, karena XAMPP dev tidak memuat ekstensi GD). */
    protected function png(string $name = 'foto.png', int $kb = 0): UploadedFile
    {
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
        if ($kb > 0) {
            $bytes .= str_repeat("\0", $kb * 1024); // data setelah IEND tetap PNG yang valid
        }

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    /** @var array<string, User> token → user Gudang palsu */
    private array $tokens = [];

    protected function bearerFor(User $user): array
    {
        $token = 'token-'.$user->id;
        if ($this->tokens === []) {
            config(['services.gudang.url' => 'http://gudang.test']);
            Http::fake(['http://gudang.test/api/auth/me' => function (Request $request) {
                $user = $this->tokens[str_replace('Bearer ', '', $request->header('Authorization')[0] ?? '')] ?? null;

                return $user
                    ? Http::response(['data' => ['id' => $user->master_user_id, 'status' => 'aktif', 'role' => $user->role]])
                    : Http::response(['message' => 'Unauthenticated.'], 401);
            }]);
        }
        $this->tokens[$token] = $user;

        return ['Authorization' => 'Bearer '.$token];
    }
}
