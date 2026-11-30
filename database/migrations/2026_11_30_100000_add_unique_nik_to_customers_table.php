<?php

use App\Models\Customer;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * NIK customer wajib unik (termasuk customer yang diarsipkan).
 *
 * NIK ganda yang sudah ada: customer paling lama tetap memakai NIK aslinya, customer
 * lain diberi NIK dummy "99" + ID customer (16 digit) agar indeks unik bisa dipasang.
 * Setiap penggantian dicatat di audit log; NIK asli perlu dilengkapi ulang oleh admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::table('customers')->select('nik')
            ->groupBy('nik')->havingRaw('COUNT(*) > 1')->pluck('nik');

        foreach ($duplicates as $nik) {
            $ids = DB::table('customers')->where('nik', $nik)->orderBy('id')->pluck('id')->slice(1);

            foreach ($ids as $id) {
                $dummy = $this->dummyNik($id);
                DB::table('customers')->where('id', $id)->update(['nik' => $dummy, 'updated_at' => now()]);

                $customer = Customer::withTrashed()->find($id);
                app(AuditLogger::class)->record('updated', Customer::AUDIT_MODULE, $customer,
                    ['nik' => $nik], ['nik' => $dummy],
                    "NIK ganda diganti dummy ({$customer?->customer_code}); lengkapi NIK asli.");
            }
        }

        Schema::table('customers', function (Blueprint $table) {
            $table->unique('nik');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique(['nik']);
        });
    }

    private function dummyNik(int $id): string
    {
        for ($n = $id; ; $n += 1000000) {
            $dummy = '99'.str_pad((string) $n, 14, '0', STR_PAD_LEFT);

            if (! DB::table('customers')->where('nik', $dummy)->exists()) {
                return $dummy;
            }
        }
    }
};
