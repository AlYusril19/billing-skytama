<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Riwayat ubah paket layanan (upgrade / downgrade / ganti harga).
 *
 * - Upgrade  : berlaku pada tanggal efektif; tagihan siklus berjalan dihitung
 *              ulang (prorata selisih harga).
 * - Downgrade: dijadwalkan mulai siklus berikutnya (status scheduled → applied).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_package_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_service_id')->constrained('customer_services')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('from_package_id')->nullable()->constrained('service_packages')->nullOnDelete();
            $table->foreignId('to_package_id')->nullable()->constrained('service_packages')->nullOnDelete();
            $table->string('from_package_name');
            $table->string('to_package_name');
            $table->decimal('from_price', 15, 2);
            $table->decimal('to_price', 15, 2);
            $table->string('direction', 20); // upgrade | downgrade | change
            $table->date('effective_date');
            $table->string('status', 20)->default('scheduled'); // scheduled | applied | cancelled
            $table->timestamp('applied_at')->nullable();
            $table->json('billing_adjustments')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['customer_service_id', 'status'], 'package_changes_service_status');
            $table->index(['status', 'effective_date'], 'package_changes_due');
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('services.change-package', 'web');

        foreach ([Permissions::SUPERADMIN, Permissions::ADMIN, Permissions::OPERATOR] as $roleName) {
            if (in_array('services.change-package', Permissions::defaultsFor($roleName), true)) {
                Role::where('name', $roleName)->where('guard_name', 'web')->first()?->givePermissionTo('services.change-package');
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('service_package_changes');
        Permission::where('name', 'services.change-package')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
