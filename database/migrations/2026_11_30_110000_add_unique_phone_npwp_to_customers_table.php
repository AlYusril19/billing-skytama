<?php

use App\Models\Customer;
use App\Rules\UniqueCustomerContact;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * No. HP & NPWP customer wajib unik (termasuk arsip), dibandingkan dalam bentuk
 * ternormalisasi (lihat UniqueCustomerContact).
 *
 * Data lama yang sama: customer paling lama tetap memakai nilainya, lainnya
 * - NPWP  : dikosongkan (NPWP "-" / tanpa angka juga dikosongkan);
 * - No. HP: diganti "DUMMY-<id>" (bukan nomor WhatsApp valid, jadi tidak ada pesan terkirim).
 * Setiap perubahan dicatat di audit log; admin perlu melengkapi data aslinya.
 */
return new class extends Migration
{
    public function up(): void
    {
        $customers = DB::table('customers')->orderBy('id')->get(['id', 'phone', 'npwp']);
        $seen = ['phone' => [], 'npwp' => []];

        foreach ($customers as $row) {
            $changes = [];

            foreach (['npwp', 'phone'] as $field) {
                if ($row->{$field} === null) {
                    continue;
                }

                $key = UniqueCustomerContact::key($field, $row->{$field});

                if ($key !== null && ! isset($seen[$field][$key])) {
                    $seen[$field][$key] = true;

                    continue;
                }

                $changes[$field] = $field === 'npwp' ? null : 'DUMMY-'.$row->id;
            }

            if ($changes === []) {
                continue;
            }

            DB::table('customers')->where('id', $row->id)->update($changes + ['updated_at' => now()]);

            $customer = Customer::withTrashed()->find($row->id);
            $old = array_intersect_key((array) $row, $changes);
            app(AuditLogger::class)->record('updated', Customer::AUDIT_MODULE, $customer, $old, $changes,
                "No. HP / NPWP ganda dibersihkan ({$customer?->customer_code}); lengkapi data asli.");
        }

        Schema::table('customers', function (Blueprint $table) {
            $table->unique('phone');
            $table->unique('npwp');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique(['phone']);
            $table->dropUnique(['npwp']);
        });
    }
};
