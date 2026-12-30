<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Notifikasi approval yang sudah diputuskan pindah ke Riwayat (mulai sekarang otomatis saat diputuskan).
 * Konfirmasi pembayaran mitra lama belum menyimpan status approval, jadi diisi dulu dari tabel sumbernya.
 */
return new class extends Migration
{
    public function up(): void
    {
        $statuses = ['pending' => 'pending', 'approved' => 'approved', 'voided' => 'approved', 'rejected' => 'rejected', 'cancelled' => 'cancelled'];
        foreach ($statuses as $source => $status) {
            DB::table('user_notifications')
                ->where('type', 'mitra.payment_confirmation')->whereNull('approval_status')
                ->whereIn('subject_id', DB::table('mitra_payment_confirmations')->where('status', $source)->select('id'))
                ->update(['approval_status' => $status, 'action_permission' => 'payments.create']);
        }

        $done = fn () => DB::table('user_notifications')
            ->where('category', 'approval')->where('approval_status', '!=', 'pending')->whereNull('archived_at');
        $done()->whereNull('read_at')->update(['read_at' => now()]);
        $done()->update(['archived_at' => now()]);
    }

    public function down(): void
    {
        // Data saja; notifikasi di Riwayat bisa dikembalikan user dari Pusat Notifikasi.
    }
};
