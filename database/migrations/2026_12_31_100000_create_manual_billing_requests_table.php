<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Tagihan manual masa migrasi: admin mengajukan per pelanggan, superadmin / owner menyetujui (permintaan owner 2026-12-31). */
return new class extends Migration
{
    private const PERMISSIONS = [
        'billings.manual-request' => [Permissions::SUPERADMIN, Permissions::ADMIN],
        'billings.manual-approve' => [Permissions::SUPERADMIN],
    ];

    public function up(): void
    {
        Schema::create('manual_billing_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->json('items'); // satu baris per layanan per bulan, dijalankan saat disetujui
            $table->boolean('excess_to_deposit')->default(false);
            $table->decimal('total_before', 15, 2);
            $table->decimal('total_after', 15, 2);
            $table->string('reason', 500);
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (self::PERMISSIONS as $name => $roles) {
            $permission = Permission::findOrCreate($name, 'web');
            Role::query()->whereIn('name', $roles)->where('guard_name', 'web')->get()
                ->each(fn (Role $role) => $role->givePermissionTo($permission));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_billing_requests');
        Permission::query()->whereIn('name', array_keys(self::PERMISSIONS))->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
