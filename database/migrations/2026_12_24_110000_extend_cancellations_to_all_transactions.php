<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pembatalan untuk semua jenis transaksi (rancangan 2026-12-24): kasir loket, setoran kolektor, konfirmasi mitra, deposit,
 * refund, dan revenue share. Baris yang dihapus disalin ke cancelled_transactions agar API finance tetap mengirim id-nya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cancelled_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_cancellation_id')->constrained('payment_cancellations')->restrictOnDelete();
            $table->string('source', 20);
            // Bukan foreign key: baris aslinya sudah dihapus.
            $table->unsignedBigInteger('original_id');
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('number', 50)->nullable();
            $table->date('transaction_date');
            $table->decimal('amount', 15, 2);
            $table->json('snapshot');
            $table->timestamp('cancelled_at')->useCurrent()->index();

            $table->unique(['source', 'original_id']);
        });

        Schema::table('payment_cancellations', function (Blueprint $table) {
            $table->string('kind', 20)->default('payment');
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->index(['kind', 'subject_id']);
        });
        Schema::table('payment_cancellations', function (Blueprint $table) {
            $table->unsignedBigInteger('payment_id')->nullable()->change();
            $table->decimal('amount', 15, 2)->change();
        });
        DB::table('payment_cancellations')->update(['subject_id' => DB::raw('payment_id')]);

        // Pembatalan yang sudah disetujui sebelum migration ini dibaca API finance dari arsip yang sama.
        DB::table('payment_cancellations')->where('status', 'approved')->orderBy('id')->each(function ($c) {
            $snapshot = json_decode((string) $c->payment_snapshot, true) ?: [];
            DB::table('cancelled_transactions')->insert([
                'payment_cancellation_id' => $c->id, 'source' => 'bayar', 'original_id' => $c->payment_id, 'customer_id' => $c->customer_id,
                'number' => $c->invoice_number, 'transaction_date' => substr((string) ($snapshot['book_date'] ?? $c->payment_date), 0, 10),
                'amount' => $c->amount, 'snapshot' => $c->payment_snapshot, 'cancelled_at' => $c->decided_at ?? $c->updated_at,
            ]);
        });

        foreach (['cashier_receipts', 'revenue_shares'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->timestamp('cancelled_at')->nullable();
                $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('cancel_reason', 500)->nullable();
            });
        }
        // Menampung alasan sepanjang formulir pembatalan.
        Schema::table('service_refunds', fn (Blueprint $table) => $table->string('cancel_reason', 500)->nullable()->change());
        Schema::table('revenue_shares', function (Blueprint $table) {
            // Waktu pencairan dicatat; updated_at ikut berubah saat dibatalkan.
            $table->timestamp('payout_recorded_at')->nullable();
            // Satu tagihan bisa punya pencairan yang dibatalkan dan penggantinya. Indeks biasa dulu: dipakai foreign key.
            $table->index('billing_id', 'revenue_shares_billing_id_idx');
        });
        Schema::table('revenue_shares', fn (Blueprint $table) => $table->dropUnique(['billing_id']));
    }

    public function down(): void
    {
        // Gagal bila sudah ada pencairan pengganti: datanya tidak boleh dihapus diam-diam.
        Schema::table('revenue_shares', fn (Blueprint $table) => $table->unique('billing_id'));
        Schema::table('revenue_shares', function (Blueprint $table) {
            $table->dropIndex('revenue_shares_billing_id_idx');
            $table->dropColumn('payout_recorded_at');
        });
        foreach (['cashier_receipts', 'revenue_shares'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('cancelled_by');
                $table->dropColumn(['cancelled_at', 'cancel_reason']);
            });
        }
        Schema::table('payment_cancellations', function (Blueprint $table) {
            $table->dropIndex(['kind', 'subject_id']);
            $table->dropColumn(['kind', 'subject_id']);
        });
        Schema::dropIfExists('cancelled_transactions');
    }
};
