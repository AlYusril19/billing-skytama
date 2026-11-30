<?php

namespace App\Http\Requests;

use App\Models\CustomerService;
use App\Services\CustomerService\FirstBillingService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomerServiceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'service_package_id' => ['required', 'exists:service_packages,id'],

            'activation_date' => ['required', 'date'],

            'billing_start_date' => ['required', 'date'],

            'billing_day' => ['required', 'integer', 'between:1,31'],

            'billing_term' => ['nullable', Rule::in(array_keys(CustomerService::BILLING_TERMS))],

            'monthly_price' => ['required', 'numeric', 'min:0'],

            'installation_fee' => ['nullable', 'numeric', 'min:0'],

            'status' => ['required', Rule::in(CustomerService::STATUSES)],

            'notes' => ['nullable', 'string'],
        ] + FirstBillingService::rules();
    }

    public function attributes(): array
    {
        return [
            'service_package_id' => 'Paket Layanan',
            'activation_date' => 'Tanggal Aktivasi',
            'billing_start_date' => 'Tanggal Mulai Billing',
            'billing_day' => 'Tanggal Billing',
            'billing_term' => 'Aturan Bayar',
            'monthly_price' => 'Harga Bulanan',
            'installation_fee' => 'Biaya Instalasi',
            'status' => 'Status',
            'notes' => 'Catatan',
        ];
    }
}
