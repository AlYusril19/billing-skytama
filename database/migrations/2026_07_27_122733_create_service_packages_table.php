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
        Schema::create('service_packages', function (Blueprint $table) {
            $table->id();

            $table->foreignId('service_catalog_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->string('package_code')->unique();

            $table->string('name');

            $table->integer('download_speed')->nullable();
            $table->integer('upload_speed')->nullable();

            $table->decimal('monthly_price', 15, 2);

            $table->decimal('installation_fee', 15, 2)->default(0);

            $table->boolean('is_active')->default(true);

            $table->text('description')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_packages');
    }
};
