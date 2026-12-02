<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Pembatasan cetak ulang kwitansi (kasir, admin KWP, kolektif):
 * - receipt_prints: setiap kali kwitansi dibuka dalam mode cetak (asli / ulang);
 * - receipt_reprint_requests: permintaan cetak ulang di luar batas, disetujui admin.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['receipts.reprint'];

    public function up(): void
    {
        Schema::create('receipt_reprint_requests', function (Blueprint $table) {
            $table->id();
            $table->morphs('printable');
            $table->string('receipt_number', 40);
            $table->string('customer_name')->nullable();
            $table->foreignId('requested_by')->constrained('users');
            $table->string('reason', 255);
            $table->string('status', 20)->default('pending'); // pending|approved|rejected|used
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::create('receipt_prints', function (Blueprint $table) {
            $table->id();
            $table->morphs('printable');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 20); // original|reprint
            $table->string('basis', 20); // first|own_limit|admin|approved
            $table->foreignId('reprint_request_id')->nullable()->constrained('receipt_reprint_requests')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }
        Role::where('name', Permissions::ADMIN)->where('guard_name', 'web')->first()
            ?->givePermissionTo(self::PERMISSIONS);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_prints');
        Schema::dropIfExists('receipt_reprint_requests');
        Permission::whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
