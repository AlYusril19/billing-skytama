<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tagihan Rp 0 (pelanggan digratiskan) yang terlanjur "belum lunas" menjadi lunas sejak terbit.
 * Tagihan baru sudah otomatis lunas di App\Models\Billing.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('billings')
            ->where('status', 'unpaid')
            ->where('total_amount', '<=', 0)
            ->update(['status' => 'paid', 'paid_at' => DB::raw('COALESCE(created_at, CURRENT_TIMESTAMP)')]);
    }

    public function down(): void
    {
        // Data saja; tagihan Rp 0 memang tidak perlu dibayar.
    }
};
