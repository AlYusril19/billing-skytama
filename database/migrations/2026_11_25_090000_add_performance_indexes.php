<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Index untuk query yang paling sering dipakai (dashboard, piutang, umur
 * piutang, review suspend, daftar billing): filter status + jatuh tempo,
 * daftar per periode, dan daftar layanan per status.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billings', function (Blueprint $table) {
            $table->index(['status', 'due_date'], 'billings_status_due_date_index');
            $table->index(['customer_id', 'status'], 'billings_customer_status_index');
        });

        Schema::table('customer_services', function (Blueprint $table) {
            $table->index('status', 'customer_services_status_index');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->index('payment_date', 'payments_payment_date_index');
        });
    }

    public function down(): void
    {
        Schema::table('billings', function (Blueprint $table) {
            $table->dropIndex('billings_status_due_date_index');
            $table->dropIndex('billings_customer_status_index');
        });

        Schema::table('customer_services', function (Blueprint $table) {
            $table->dropIndex('customer_services_status_index');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex('payments_payment_date_index');
        });
    }
};
