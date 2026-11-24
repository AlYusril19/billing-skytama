<?php

namespace App\Helpers;

use App\Models\Customer;
use App\Models\CustomerService;

class CodeGenerator
{
    /**
     * Generate Customer Code
     * Contoh: CUS000001
     */
    public static function customerCode(): string
    {
        $lastCustomer = Customer::withTrashed()
            ->orderByDesc('id')
            ->first();

        $number = $lastCustomer ? $lastCustomer->id + 1 : 1;

        return 'CUS' . str_pad($number, 6, '0', STR_PAD_LEFT);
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