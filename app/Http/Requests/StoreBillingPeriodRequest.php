<?php

namespace App\Http\Requests;

use App\Models\BillingPeriod;
use App\Services\BillingPeriod\BillingPeriodService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreBillingPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'month' => [
                'required',
                'integer',
                'between:1,12',
                function (string $attribute, mixed $value, Closure $fail) {
                    $year = (int) $this->input('year');

                    if ($year && BillingPeriod::withTrashed()
                        ->where('code', BillingPeriodService::codeFor($year, (int) $value))
                        ->exists()) {
                        $fail('Periode untuk bulan dan tahun ini sudah ada.');
                    }
                },
            ],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'billing_date' => ['required', 'date'],
        ];
    }

    public function attributes(): array
    {
        return [
            'month' => 'bulan',
            'year' => 'tahun',
            'billing_date' => 'tanggal penagihan',
        ];
    }
}
