<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCustomerRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'pic' => ['nullable', 'string', 'max:255'],

            'nik' => ['nullable', 'digits:16'],
            'npwp' => ['nullable', 'max:30'],

            'email' => ['nullable', 'email'],
            'phone' => ['required', 'string', 'max:20'],

            'village' => ['nullable', 'string', 'max:100'],
            'address' => ['required', 'string'],

            'latitude' => ['nullable', 'numeric'],
            'longitude' => ['nullable', 'numeric'],

            'google_maps_url' => ['nullable', 'url'],

            'installation_location' => ['nullable', 'string'],
            'installation_date' => ['nullable', 'date'],

            'status' => ['required', Rule::in(array_keys(Customer::STATUSES))],

            'notes' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama customer wajib diisi.',
            'phone.required' => 'Nomor telepon wajib diisi.',
            'address.required' => 'Alamat wajib diisi.',
            'status.required' => 'Status customer wajib dipilih.',
        ];
    }
}
