<?php

namespace App\Helpers;

use App\Models\CustomerService;
use App\Services\Customer\CustomerCodeGenerator;

class CodeGenerator
{
    /**
     * Kode customer sesuai format di Konfigurasi → Kode Pelanggan
     * (bawaan CUS000001). Lihat CustomerCodeGenerator.
     */
    public static function customerCode(): string
    {
        return app(CustomerCodeGenerator::class)->next();
    }

    /**
     * Generate Service Number
     * Contoh: SVC000001
     */
    public static function serviceCode(): string
    {
        $lastService = CustomerService::withTrashed()
            ->orderByDesc('id')
            ->first();

        $number = $lastService ? $lastService->id + 1 : 1;

        return 'SVC' . str_pad($number, 6, '0', STR_PAD_LEFT);
    }
}