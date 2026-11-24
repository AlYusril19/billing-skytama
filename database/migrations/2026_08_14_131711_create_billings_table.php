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
        Schema::create('billings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_period_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('customer_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('customer_service_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->string('invoice_number')->unique();

            // Snapshot
            $table->string('customer_name');

            $table->string('service_number');

            $table->string('package_name');

            $table->decimal('monthly_price',12,2);

            $table->decimal('installation_fee',12,2)
                ->default(0);

            $table->decimal('discount',12,2)
                ->default(0);

            $table->decimal('tax',12,2)
                ->default(0);

            $table->decimal('total_amount',12,2);

            $table->date('due_date');

            $table->enum('status',[
                'unpaid',
                'paid',
                'cancelled',
            ])->default('unpaid');

            $table->timestamp('paid_at')
                ->nullable();

            $table->text('notes')
                ->nullable();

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
        Schema::dropIfExists('billings');
    }
};
