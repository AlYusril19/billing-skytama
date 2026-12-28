<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Operator mengajukan take down / koreksi tagihan, admin menyetujui (permintaan owner 2026-12-28). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_takedown_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_id')->constrained('billings')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('invoice_number');
            $table->string('action', 20); // cancel | correct
            $table->json('payload'); // isian form koreksi, dijalankan saat disetujui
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
        $permission = Permission::findOrCreate('billings.takedown-request', 'web');
        Role::query()->whereIn('name', [Permissions::SUPERADMIN, Permissions::OPERATOR])->where('guard_name', 'web')->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permission));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_takedown_requests');
        Permission::query()->where('name', 'billings.takedown-request')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
