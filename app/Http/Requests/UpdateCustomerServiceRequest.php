<?php

namespace App\Http\Requests;

use App\Models\CustomerService;
use App\Services\CustomerService\DedicatedPricing;
use App\Services\CustomerService\FirstBillingService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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

            'billing_term' => ['nullable', Rule::in(array_keys(CustomerService::BILLING_TERMS))],

            // Dedicated: harga dihitung dari harga pokok kesepakatan + komponen.
            'monthly_price' => ['required_without:base_price', 'nullable', 'numeric', 'min:0'],

            'installation_fee' => ['nullable', 'numeric', 'min:0'],

            'status' => ['required', Rule::in(CustomerService::STATUSES)],

            'notes' => ['nullable', 'string'],
        ] + DedicatedPricing::rules() + DedicatedPricing::cashbackRules() + FirstBillingService::rules();
    }

    /**
     * Phase 11 (K11): layanan yang terpetakan ke PPPoE tidak boleh diubah
     * aktif ↔ suspend lewat form, karena harus lewat tindakan jaringan
     * (Review Suspend / Review Restore) yang disetujui & terverifikasi.
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $service = $this->route('service');

            if (! $service instanceof CustomerService) {
                return;
            }

            // Aturan bayar tidak boleh berubah setelah ada tagihan (siklus yang ditagih bergeser).
            if ($this->filled('billing_term') && $this->input('billing_term') !== ($service->billing_term ?: CustomerService::TERM_PREPAID)
                && $service->billings()->exists()) {
                $validator->errors()->add('billing_term', 'Aturan bayar tidak bisa diubah karena layanan sudah punya tagihan.');
            }

            // Paket & harga layanan yang sudah berjalan diubah lewat Ubah Paket (prorata / jadwal).
            if ($service->status !== CustomerService::STATUS_PENDING) {
                if ((string) $this->input('service_package_id') !== (string) $service->service_package_id) {
                    $validator->errors()->add('service_package_id', 'Paket layanan yang sudah berjalan diubah lewat menu Ubah Paket.');
                }
                if (is_numeric($this->input('monthly_price')) && abs((float) $this->input('monthly_price') - (float) $service->monthly_price) >= 0.01) {
                    $validator->errors()->add('monthly_price', 'Harga layanan yang sudah berjalan diubah lewat menu Ubah Paket.');
                }
            }

            if (! $service->isNetworkMapped()) {
                return;
            }

            $from = $service->status;
            $to = $this->input('status');
            $locked = [CustomerService::STATUS_ACTIVE, CustomerService::STATUS_SUSPENDED];

            if ($from !== $to && in_array($from, $locked, true) && in_array($to, $locked, true)) {
                $validator->errors()->add('status', 'Layanan ini terhubung ke PPPoE: suspend / aktifkan kembali lewat Review Suspend atau Review Restore.');
            }
        }];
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
            'base_price' => 'Harga Pokok Kesepakatan',
            'bandwidth_down' => 'Bandwidth Download',
            'bandwidth_up' => 'Bandwidth Upload',
            'cashback_amount' => 'Cashback per Bulan',
            'cashback_payout_day' => 'Tanggal Cair Cashback',
            'installation_fee' => 'Biaya Instalasi',
            'status' => 'Status',
            'notes' => 'Catatan',
        ];
    }
}
