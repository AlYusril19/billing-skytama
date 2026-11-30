<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Penagihan kolektif: petugas, tim, PIC desa, penugasan per periode,
 * kunjungan, setoran (approval → Payment existing), target petugas/tim.
 *
 * Tidak ada tabel Billing yang diubah. Riwayat tidak pernah dihapus:
 * penugasan & PIC diganti dengan menutup baris lama (ended_at) lalu membuat baris baru.
 */
return new class extends Migration
{
    /** Permission yang dibuat migration ini (daftar tetap; grup di Permissions bisa berubah). */
    private const PERMISSIONS = [
        'collection.view', 'collection.assign', 'collection.reassign', 'collection.collectors',
        'collection.tasks', 'collection.visit', 'collection.receive-payment', 'collection.approve-payment',
        'collection.target-manage', 'collection.report',
    ];

    public function up(): void
    {
        Schema::create('collection_teams', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('collection_collectors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('collection_teams')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->string('notes', 255)->nullable();
            $table->dateTime('activated_at')->nullable();
            $table->dateTime('deactivated_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('collection_village_pics', function (Blueprint $table) {
            $table->id();
            $table->string('village_key', 150);
            $table->string('village_name', 150);
            $table->foreignId('collector_user_id')->constrained('users');
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->string('notes', 255)->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['village_key', 'ended_at']);
        });

        Schema::create('collection_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_period_id')->constrained('billing_periods');
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('customer_service_id')->nullable()->constrained('customer_services')->nullOnDelete();
            $table->foreignId('collector_user_id')->nullable()->constrained('users');
            $table->foreignId('team_id')->nullable()->constrained('collection_teams')->nullOnDelete(); // snapshot tim petugas
            $table->string('source', 20); // village | individual | unassigned
            $table->string('village_key', 150)->nullable();
            $table->string('village_name', 150)->nullable();
            $table->decimal('responsibility_amount', 15, 2)->default(0); // snapshot outstanding saat ditugaskan
            $table->string('last_visit_status', 30)->default('not_visited');
            $table->dateTime('last_visit_at')->nullable();
            $table->dateTime('assigned_at');
            $table->dateTime('ended_at')->nullable();
            $table->string('end_reason', 30)->nullable(); // reassigned | village_pic_changed | excluded
            $table->string('notes', 500)->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['billing_period_id', 'customer_id', 'ended_at'], 'coll_assign_period_customer_idx');
            $table->index(['collector_user_id', 'ended_at']);
            $table->index(['billing_period_id', 'village_key']);
        });

        Schema::create('collection_assignment_billings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained('collection_assignments')->cascadeOnDelete();
            $table->foreignId('billing_id')->constrained('billings');
            $table->decimal('outstanding_snapshot', 15, 2);
            $table->unique(['assignment_id', 'billing_id']);
        });

        Schema::create('collection_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained('collection_assignments');
            $table->foreignId('collector_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 30);
            $table->dateTime('visited_at');
            $table->string('notes', 1000)->nullable();
            $table->string('reason', 500)->nullable();
            $table->date('promised_date')->nullable();
            $table->timestamps();
            $table->index(['assignment_id', 'visited_at']);
        });

        Schema::create('collection_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained('collection_assignments');
            $table->foreignId('billing_id')->constrained('billings');
            $table->foreignId('collector_user_id')->constrained('users');
            $table->decimal('amount', 15, 2);
            $table->date('received_at');
            $table->string('payment_method', 30)->default('cash');
            $table->string('reference_number', 100)->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('proof_path')->nullable();
            $table->string('status', 20)->default('pending'); // pending | approved | rejected
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->foreignId('payment_id')->nullable()->unique()->constrained('payments')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['billing_id', 'status']);
        });

        Schema::create('collection_collector_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_period_id')->constrained('billing_periods');
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->foreignId('team_id')->nullable()->constrained('collection_teams');
            $table->decimal('target_1', 5, 2);
            $table->decimal('target_2', 5, 2);
            $table->boolean('is_custom')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['billing_period_id', 'user_id', 'team_id'], 'collection_targets_scope_unique');
        });

        // Permission grup `collection` + role sistem `kolektif` (App\Support\Permissions).
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }
        $kolektif = Role::findOrCreate(Permissions::COLLECTOR, 'web');
        foreach (self::PERMISSIONS as $name) {
            foreach ([Permissions::SUPERADMIN, Permissions::ADMIN, Permissions::OPERATOR, Permissions::COLLECTOR] as $roleName) {
                if (in_array($name, Permissions::defaultsFor($roleName), true)) {
                    Role::where('name', $roleName)->where('guard_name', 'web')->first()?->givePermissionTo($name);
                }
            }
        }
        unset($kolektif);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_collector_targets');
        Schema::dropIfExists('collection_receipts');
        Schema::dropIfExists('collection_visits');
        Schema::dropIfExists('collection_assignment_billings');
        Schema::dropIfExists('collection_assignments');
        Schema::dropIfExists('collection_village_pics');
        Schema::dropIfExists('collection_collectors');
        Schema::dropIfExists('collection_teams');

        Permission::whereIn('name', self::PERMISSIONS)->delete();
        Role::where('name', Permissions::COLLECTOR)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
