<?php

namespace App\Http\Requests;

use App\Models\Customer;
use App\Rules\UniqueCustomerContact;
use App\Services\Customer\CustomerService;
use Illuminate\Contracts\Validation\ValidationRule;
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

    /** NPWP "-" berarti tidak ada NPWP (bukan nilai yang harus unik). */
    protected function prepareForValidation(): void
    {
        // Alias sama dengan nama KTP tidak perlu disimpan.
        $alias = is_string($this->input('alias')) ? trim($this->input('alias')) : null;
        if ($alias === '' || ($alias !== null && mb_strtolower($alias) === mb_strtolower(trim((string) $this->input('name'))))) {
            $this->merge(['alias' => null]);
        }

        if (is_string($this->input('npwp')) && trim($this->input('npwp'), ' -.') === '') {
            $this->merge(['npwp' => null]);
        }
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
            'alias' => ['nullable', 'string', 'max:150'],
            'company' => ['nullable', 'string', 'max:255'],
            'pic' => ['nullable', 'string', 'max:255'],

            // NIK unik, termasuk customer yang diarsipkan.
            'nik' => ['required', 'digits:16', Rule::unique('customers', 'nik')->ignore($this->customerId())],
            'npwp' => ['nullable', 'string', 'max:25', new UniqueCustomerContact('npwp', $this->customerId())],

            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:20', new UniqueCustomerContact('phone', $this->customerId())],

            'village' => ['nullable', 'string', 'max:100'],
            'address' => ['required', 'string'],

            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],

            'google_maps_url' => ['required', 'url', 'max:2000'],

            'installation_location' => ['nullable', 'string', 'max:255'],
            'installation_date' => ['nullable', 'date'],

            'status' => ['required', Rule::in(array_keys(Customer::STATUSES))],

            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /** Customer yang diubah: model (web) atau kode/ID (API). */
    private function customerId(): ?int
    {
        $customer = $this->route('customer');

        if ($customer instanceof Customer) {
            return $customer->id;
        }

        return $customer === null ? null
            : rescue(fn () => app(CustomerService::class)->findByIdentifier((string) $customer, withArchived: true)->id, report: false);
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama customer wajib diisi.',
            'phone.required' => 'Nomor telepon wajib diisi.',
            'nik.required' => 'NIK wajib diisi.',
            'nik.digits' => 'NIK harus 16 digit angka.',
            'nik.unique' => 'NIK sudah dipakai customer lain (termasuk arsip).',
            'google_maps_url.required' => 'Link Google Maps wajib diisi.',
            'google_maps_url.url' => 'Link Google Maps harus berupa URL yang valid.',
            'address.required' => 'Alamat wajib diisi.',
            'status.required' => 'Status customer wajib dipilih.',
        ];
    }
}
