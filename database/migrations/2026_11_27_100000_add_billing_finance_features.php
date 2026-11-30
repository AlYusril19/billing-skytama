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
 * Target penagihan, deposit / saldo pelanggan, kompensasi, prorata & kebijakan
 * tagihan awal.
 *
 * Data lama tidak diubah: kolom baru nullable, billing lama tanpa snapshot
 * dianggap tagihan penuh (subscription_amount = monthly_price).
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'services.first-billing', 'billing.prorate',
        'deposits.view', 'deposits.create', 'deposits.allocate', 'deposits.refund',
        'compensations.view', 'compensations.create', 'compensations.approve',
        'collection-target.view', 'collection-target.manage',
    ];

    private const CONFIGURATIONS = [
        ['key' => 'prorate_enabled', 'value' => '0', 'type' => 'boolean', 'group' => 'billing',
            'description' => 'Prorata: tagih sesuai hari layanan saat aktivasi, suspend & restore'],
        ['key' => 'collection_target_1', 'value' => '95', 'type' => 'integer', 'group' => 'collection',
            'description' => 'Target penagihan 1 (%)'],
        ['key' => 'collection_target_2', 'value' => '100', 'type' => 'integer', 'group' => 'collection',
            'description' => 'Target penagihan 2 (%)'],
    ];

    public function up(): void
    {
        Schema::table('billings', function (Blueprint $table) {
            // regular | prorate (aktivasi) | restore (pemulihan setelah suspend)
            $table->string('billing_type', 20)->default('regular')->after('invoice_number');
            $table->date('period_start')->nullable()->after('package_name');
            $table->date('period_end')->nullable()->after('period_start');
            $table->unsignedSmallInteger('period_days')->nullable()->after('period_end');
            $table->unsignedSmallInteger('billed_days')->nullable()->after('period_days');
            // Harga langganan setelah prorata; null = tagihan lama (= monthly_price).
            $table->decimal('subscription_amount', 12, 2)->nullable()->after('monthly_price');
            $table->json('prorate_snapshot')->nullable()->after('subscription_amount');
        });

        Schema::table('customer_services', function (Blueprint $table) {
            $table->string('first_billing_policy', 30)->nullable()->after('billing_day');
            $table->json('first_billing_snapshot')->nullable()->after('first_billing_policy');
        });

        Schema::create('customer_deposits', function (Blueprint $table) {
            $table->id();
            $table->string('deposit_number')->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            // Terisi = hanya boleh dipakai untuk layanan ini.
            $table->foreignId('customer_service_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->decimal('allocated_amount', 12, 2)->default(0);
            $table->decimal('refunded_amount', 12, 2)->default(0);
            // manual | first_billing | online | overpayment | adjustment
            $table->string('source', 20);
            // false = bukan uang masuk baru (mis. kelebihan dari penyesuaian tagihan).
            $table->boolean('is_cash')->default(true);
            $table->string('payment_method', 50)->nullable();
            $table->string('reference_number', 100)->nullable();
            $table->date('received_date');
            $table->text('notes')->nullable();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('online_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('billing_id')->nullable()->constrained()->nullOnDelete();
            // Cegah deposit ganda dari proses otomatis / form yang dikirim dua kali.
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['customer_id', 'received_date']);
            $table->index('received_date');
        });

        Schema::create('deposit_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_deposit_id')->constrained()->restrictOnDelete();
            $table->foreignId('billing_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->boolean('automatic')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique('payment_id');
            $table->index('billing_id');
        });

        Schema::create('deposit_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_deposit_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('refund_date');
            $table->string('payment_method', 50)->nullable();
            $table->string('reference_number', 100)->nullable();
            $table->text('reason');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index('refund_date');
        });

        Schema::create('customer_compensations', function (Blueprint $table) {
            $table->id();
            $table->string('compensation_number')->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_service_id')->constrained()->restrictOnDelete();
            $table->foreignId('billing_period_id')->constrained()->restrictOnDelete();
            $table->string('method', 20); // downtime | percentage
            $table->dateTime('downtime_start')->nullable();
            $table->dateTime('downtime_end')->nullable();
            $table->unsignedInteger('downtime_minutes')->nullable();
            $table->date('cycle_start');
            $table->date('cycle_end');
            $table->unsignedInteger('cycle_minutes')->nullable();
            $table->decimal('percentage', 5, 2)->nullable();
            $table->decimal('base_price', 12, 2);
            $table->decimal('amount', 12, 2);
            $table->decimal('applied_amount', 12, 2)->default(0);
            // pending → approved → applied | cancelled
            $table->string('status', 20)->default('pending');
            $table->text('reason');
            $table->json('calculation')->nullable();
            $table->string('group_key', 40)->nullable(); // satu gangguan yang dipecah per siklus
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['customer_service_id', 'status']);
            $table->index(['billing_period_id', 'status']);
        });

        Schema::create('compensation_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_compensation_id')->constrained()->restrictOnDelete();
            $table->foreignId('billing_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->timestamp('created_at')->nullable();

            $table->unique(['customer_compensation_id', 'billing_id'], 'compensation_applications_unique'); // nama default > 64 karakter (batas MySQL)
            $table->index('billing_id');
        });

        // Snapshot target per periode: perubahan target global tidak mengubah periode lama.
        Schema::create('collection_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_period_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('target_1', 5, 2);
            $table->decimal('target_2', 5, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        foreach (self::CONFIGURATIONS as $configuration) {
            if (! DB::table('configurations')->where('key', $configuration['key'])->exists()) {
                DB::table('configurations')->insert($configuration + ['created_at' => now(), 'updated_at' => now()]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }

        foreach ([Permissions::SUPERADMIN, Permissions::ADMIN, Permissions::OPERATOR] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            $role?->givePermissionTo(array_values(array_intersect(self::PERMISSIONS, Permissions::defaultsFor($roleName))));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_targets');
        Schema::dropIfExists('compensation_applications');
        Schema::dropIfExists('customer_compensations');
        Schema::dropIfExists('deposit_refunds');
        Schema::dropIfExists('deposit_allocations');
        Schema::dropIfExists('customer_deposits');

        Schema::table('customer_services', function (Blueprint $table) {
            $table->dropColumn(['first_billing_policy', 'first_billing_snapshot']);
        });

        Schema::table('billings', function (Blueprint $table) {
            $table->dropColumn(['billing_type', 'period_start', 'period_end', 'period_days', 'billed_days', 'subscription_amount', 'prorate_snapshot']);
        });

        DB::table('configurations')->whereIn('key', array_column(self::CONFIGURATIONS, 'key'))->delete();

        Permission::whereIn('name', self::PERMISSIONS)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
