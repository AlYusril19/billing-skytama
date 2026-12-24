<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Jejak uang untuk API finance (rancangan 2026-12-24): kas tunai perusahaan, kas penerima, rekening / kas sumber,
 * foto bukti, dan penghubung antar baris. Hanya menambah; data lama tidak diisi (keputusan owner: finance mulai dari
 * tanggal tertentu dengan saldo awal sendiri).
 */
return new class extends Migration
{
    private const OUTGOING = ['deposit_refunds', 'service_refunds', 'revenue_shares'];

    public function up(): void
    {
        Schema::create('cash_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
        foreach (['Cash Finance', 'Kas Brankas'] as $i => $name) {
            DB::table('cash_accounts')->insert(['name' => $name, 'is_default' => $i === 0, 'sort_order' => $i + 1, 'created_at' => now(), 'updated_at' => now()]);
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('cash_account_id')->nullable()->constrained('cash_accounts')->restrictOnDelete();
            $table->foreignId('online_payment_id')->nullable()->constrained('online_payments')->nullOnDelete();
            // Tanggal uang masuk kas bila berbeda dari tanggal bayar (setoran tunai kolektor: tanggal disahkan).
            $table->date('book_date')->nullable();
            $table->string('receipt_group', 40)->nullable();
            $table->string('proof_path')->nullable();
            $table->index('updated_at', 'payments_updated_at_idx');
        });
        Schema::table('customer_deposits', function (Blueprint $table) {
            $table->foreignId('cash_account_id')->nullable()->constrained('cash_accounts')->restrictOnDelete();
            $table->string('receipt_group', 40)->nullable();
            $table->string('proof_path')->nullable();
            $table->index('updated_at', 'customer_deposits_updated_at_idx');
        });
        foreach (self::OUTGOING as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->foreignId('source_account_id')->nullable()->constrained('company_bank_accounts')->restrictOnDelete();
                $table->foreignId('source_cash_id')->nullable()->constrained('cash_accounts')->restrictOnDelete();
                $table->string('recipient_bank', 100)->nullable();
                $table->string('recipient_account_number', 50)->nullable();
                $table->string('recipient_account_name', 150)->nullable();
                $table->string('proof_path')->nullable();
                if ($name === 'deposit_refunds') {
                    $table->foreignId('service_refund_id')->nullable()->constrained('service_refunds')->restrictOnDelete();
                    $table->index('created_at', 'deposit_refunds_created_at_idx');
                } else {
                    $table->index('updated_at', $name.'_updated_at_idx');
                }
            });
        }
        Schema::table('online_payments', function (Blueprint $table) {
            $table->boolean('is_sandbox')->nullable();
            $table->index('updated_at', 'online_payments_updated_at_idx');
        });
        Schema::table('payment_cancellations', fn (Blueprint $table) => $table->index('decided_at', 'payment_cancellations_decided_at_idx'));

        // Hanya superadmin; klien API Web Finance dicentang manual di menu Klien API.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permission = Permission::findOrCreate('finance.read', 'web');
        Role::query()->where('name', Permissions::SUPERADMIN)->where('guard_name', 'web')->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permission));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->where('name', 'finance.read')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Schema::table('payment_cancellations', fn (Blueprint $table) => $table->dropIndex('payment_cancellations_decided_at_idx'));
        Schema::table('online_payments', function (Blueprint $table) {
            $table->dropIndex('online_payments_updated_at_idx');
            $table->dropColumn('is_sandbox');
        });
        foreach (self::OUTGOING as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                if ($name === 'deposit_refunds') {
                    $table->dropIndex('deposit_refunds_created_at_idx');
                    $table->dropConstrainedForeignId('service_refund_id');
                } else {
                    $table->dropIndex($name.'_updated_at_idx');
                }
                $table->dropConstrainedForeignId('source_account_id');
                $table->dropConstrainedForeignId('source_cash_id');
                $table->dropColumn(['recipient_bank', 'recipient_account_number', 'recipient_account_name', 'proof_path']);
            });
        }
        Schema::table('customer_deposits', function (Blueprint $table) {
            $table->dropIndex('customer_deposits_updated_at_idx');
            $table->dropConstrainedForeignId('cash_account_id');
            $table->dropColumn(['receipt_group', 'proof_path']);
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex('payments_updated_at_idx');
            $table->dropConstrainedForeignId('cash_account_id');
            $table->dropConstrainedForeignId('online_payment_id');
            $table->dropColumn(['book_date', 'receipt_group', 'proof_path']);
        });
        Schema::dropIfExists('cash_accounts');
    }
};
