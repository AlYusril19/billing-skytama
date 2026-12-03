<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Rating pelanggan semu (1–10), hasil hitung otomatis `customers:rate`.
 * Tabel turunan: boleh dikosongkan & dihitung ulang kapan saja. Tidak menulis
 * kolom apa pun ke customers / billings.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['customer-ratings.view'];

    public function up(): void
    {
        Schema::create('customer_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->unique()->constrained('customers')->cascadeOnDelete();
            $table->foreignId('customer_service_id')->nullable()->constrained('customer_services')->nullOnDelete();
            $table->unsignedTinyInteger('score');           // 1..10
            $table->decimal('score_raw', 5, 2);             // 0..100 (urutan halus antar skor sama)
            $table->string('tier', 10);                     // high | medium | low
            $table->boolean('raffle_eligible')->default(false);
            $table->string('service_status', 20);           // active | suspended (saat dihitung)
            $table->unsignedSmallInteger('tenure_months')->default(0);
            $table->unsignedSmallInteger('overdue_count')->default(0);
            $table->decimal('overdue_amount', 15, 2)->default(0);
            $table->decimal('outstanding_amount', 15, 2)->default(0);
            $table->json('components');                     // rincian per komponen
            $table->string('formula_version', 20);
            $table->timestamp('calculated_at');
            $table->timestamps();

            $table->index(['score', 'score_raw']);
            $table->index(['raffle_eligible', 'score']);
            $table->index('calculated_at');
        });

        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }
        foreach ([Permissions::ADMIN, Permissions::OPERATOR] as $role) {
            Role::where('name', $role)->where('guard_name', 'web')->first()
                ?->givePermissionTo(self::PERMISSIONS);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_ratings');
        Permission::whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
