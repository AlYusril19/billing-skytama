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
        Schema::table('customer_services', function (Blueprint $table) {
            $table->date('suspension_tolerance_until')
                ->nullable()
                ->after('status');

            $table->text('suspension_tolerance_note')
                ->nullable()
                ->after('suspension_tolerance_until');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customer_services', function (Blueprint $table) {
            $table->dropColumn([
                'suspension_tolerance_until',
                'suspension_tolerance_note',
            ]);
        });
    }
};
