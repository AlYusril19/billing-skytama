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
        Schema::create('customers', function (Blueprint $table) {
            $table->id();

            $table->string('customer_code')->unique();

            // Identitas
            $table->string('name');
            $table->string('company')->nullable();
            $table->string('pic')->nullable();

            $table->string('nik',20)->nullable();
            $table->string('npwp',25)->nullable();

            // Kontak
            $table->string('email')->nullable();
            $table->string('phone')->nullable();

            // Lokasi
            $table->string('village')->nullable();

            $table->text('address')->nullable();

            $table->decimal('latitude',10,7)->nullable();
            $table->decimal('longitude',10,7)->nullable();

            $table->text('google_maps_url')->nullable();

            // Informasi
            $table->string('installation_location')->default('Rumah');

            $table->date('installation_date')->nullable();

            $table->string('status')->default('active');

            $table->text('notes')->nullable();

            // Audit
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
