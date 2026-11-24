<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * Tambah layanan dari menu "Layanan Pelanggan": customer dipilih di form.
 */
class StoreAnyCustomerServiceRequest extends StoreCustomerServiceRequest
{
    public function rules(): array
    {
        return [
            'customer_id' => [
                'required',
                'integer',
                Rule::exists('customers', 'id')->whereNull('deleted_at'),
            ],
        ] + parent::rules();
    }

    public function attributes(): array
    {
        return ['customer_id' => 'Customer'] + parent::attributes();
    }

    public function messages(): array
    {
        return [
            'customer_id.required' => 'Pilih customer terlebih dahulu.',
            'customer_id.exists' => 'Customer tidak ditemukan atau sudah diarsipkan.',
        ];
    }
}
