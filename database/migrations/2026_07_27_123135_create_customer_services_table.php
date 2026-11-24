<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('customer_services', function (Blueprint $table) {
            $table->id();

            $table->foreignId('customer_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('service_package_id')
                ->constrained()
                ->restrictOnDelete();

            $table->string('service_number')->unique();

            // Tanggal
            $table->date('activation_date')->nullable();
            $table->date('billing_start_date')->nullable();

            // Billing
            $table->unsignedTinyInteger('billing_day')->nullable(); // 1-28

            // Harga (snapshot saat pelanggan berlangganan)
            $table->decimal('monthly_price', 15, 2);
            $table->decimal('installation_fee', 15, 2)->default(0);

            // Status layanan
            $table->string('status')->default('pending');
            // pending | active | suspended | terminated

            // Catatan
            $table->text('notes')->nullable();

            // Audit
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_services');
    }
};
