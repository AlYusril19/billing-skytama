<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data finance pembayaran gateway (Duitku):
 * - net_amount      : uang bersih yang diterima perusahaan (nominal − biaya admin bila ditanggung merchant)
 * - fee_source      : asal biaya admin: gateway (cek status Duitku) / manual (diisi admin)
 * - fee_checked_at  : terakhir biaya admin dicoba diambil dari gateway
 * - settlement_date : tanggal dana dicairkan gateway ke rekening (settlementDate dari callback)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_payments', function (Blueprint $table) {
            $table->decimal('net_amount', 15, 2)->nullable()->after('fee');
            $table->string('fee_source', 10)->nullable()->after('net_amount');
            $table->timestamp('fee_checked_at')->nullable()->after('fee_source');
            $table->date('settlement_date')->nullable()->after('paid_at');
            $table->index(['status', 'paid_at']);
        });

        // Transaksi lama yang sudah punya fee dari cek status Duitku.
        DB::table('online_payments')->whereNotNull('fee')->update([
            'fee_source' => 'gateway',
            'net_amount' => DB::raw('amount - fee'),
        ]);

        // settlementDate yang sudah tersimpan di payload callback.
        DB::table('online_payments')->whereNotNull('callback_payload')->orderBy('id')
            ->select(['id', 'callback_payload'])
            ->each(function ($row) {
                $date = json_decode((string) $row->callback_payload, true)['settlementDate'] ?? null;
                if (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}/', $date)) {
                    DB::table('online_payments')->where('id', $row->id)->update(['settlement_date' => substr($date, 0, 10)]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('online_payments', function (Blueprint $table) {
            $table->dropIndex(['status', 'paid_at']);
            $table->dropColumn(['net_amount', 'fee_source', 'fee_checked_at', 'settlement_date']);
        });
    }
};
