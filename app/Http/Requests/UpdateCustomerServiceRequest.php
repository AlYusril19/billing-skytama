<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use App\Models\CustomerService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCustomerServiceRequest extends FormRequest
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

            'monthly_price' => ['required', 'numeric', 'min:0'],

            'installation_fee' => ['nullable', 'numeric', 'min:0'],

            'status' => ['required', Rule::in(CustomerService::STATUSES)],

            'notes' => ['nullable', 'string'],
        ];
    }

    public function attributes(): array
    {
        return [
            'service_package_id' => 'Paket Layanan',
            'activation_date' => 'Tanggal Aktivasi',
            'billing_start_date' => 'Tanggal Mulai Billing',
            'billing_day' => 'Tanggal Billing',
            'monthly_price' => 'Harga Bulanan',
            'installation_fee' => 'Biaya Instalasi',
            'status' => 'Status',
            'notes' => 'Catatan',
        ];
    }
}
