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
        Schema::create('service_connections', function (Blueprint $table) {
            $table->id();

            $table->foreignId('customer_service_id')
                ->constrained()
                ->cascadeOnDelete();

            // PPPoE
            $table->string('pppoe_username')->nullable();
            $table->string('pppoe_password')->nullable();

            // IP
            $table->string('ip_address')->nullable();
            $table->string('mac_address')->nullable();

            // GPON / EPON
            $table->string('olt')->nullable();
            $table->string('pon')->nullable();
            $table->string('onu_sn')->nullable();
            $table->string('onu_model')->nullable();
            $table->string('port')->nullable();

            // VLAN
            $table->integer('vlan')->nullable();

            // Radius / Mikrotik
            $table->string('profile')->nullable();

            // Status koneksi
            $table->boolean('is_active')->default(true);

            $table->text('notes')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_connections');
    }
};
