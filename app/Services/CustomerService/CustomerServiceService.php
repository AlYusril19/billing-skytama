<?php

namespace App\Services\CustomerService;

use App\Models\Customer;
use App\Models\CustomerService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerServiceService
{
    public function paginate(?Customer $customer = null)
    {
        return $this->filter([], $customer);
    }

    /**
     * Daftar layanan dengan filter: search (no. layanan, kode/nama customer),
     * status, service_package_id. $customer membatasi ke satu customer.
     */
    public function filter(array $filters, ?Customer $customer = null)
    {
        $search = $filters['search'] ?? null;

        return CustomerService::query()
            ->with(['customer', 'package.catalog'])
            ->whereHas('customer') // customer arsip tidak ditampilkan
            ->when($customer, fn ($q) => $q->where('customer_id', $customer->id))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['service_package_id'] ?? null, fn ($q, $id) => $q->where('service_package_id', $id))
            ->when($search, fn ($q) => $q->where(fn ($q) => $q
                ->where('service_number', 'like', "%{$search}%")
                ->orWhereHas('customer', fn ($c) => $c
                    ->nameLike($search)
                    ->orWhere('customer_code', 'like', "%{$search}%"))))
            ->latest()
            ->paginate(config('app.pagination'))
            ->withQueryString();
    }

    /** Pilihan customer untuk form tambah layanan (tanpa customer arsip & yang sudah punya layanan). */
    public function customerOptions(): Collection
    {
        return Customer::query()
            ->whereDoesntHave('services')
            ->orderBy('name')
            ->get(['id', 'customer_code', 'name', 'alias', 'village', 'phone', 'status']);
    }

    public function generateServiceNumber(): string
    {
        $last = CustomerService::withTrashed()
            ->latest('id')
            ->first();

        $number = $last ? $last->id + 1 : 1;

        return 'SVC'.str_pad($number, 6, '0', STR_PAD_LEFT);
    }

    public function create(array $data): CustomerService
    {
        [$data, $policy, $payment] = $this->splitFirstBilling($data);

        $data['service_number'] = $this->generateServiceNumber();
        $data['created_by'] = Auth::id();
        $data['updated_by'] = Auth::id();

        return DB::transaction(function () use ($data, $policy, $payment) {
            // Kunci customer agar dua permintaan bersamaan tidak membuat dua layanan.
            Customer::query()->whereKey($data['customer_id'] ?? 0)->lockForUpdate()->first();

            try {
                $service = CustomerService::create($this->normalize($data));
            } catch (\DomainException $e) {
                throw ValidationException::withMessages(['customer_id' => $e->getMessage()]);
            }

            // Prorata aktif: tagihan awal sesuai kebijakan (prorata / bulan berikutnya).
            app(FirstBillingService::class)->apply($service, $policy, $payment);

            return $service->fresh();
        });
    }

    /**
     * Pisahkan input kebijakan tagihan awal. Tanpa permission services.first-billing
     * dipakai kebijakan bawaan (prorata saja); pembayaran awal butuh payments.create
     * (melunasi tagihan awal).
     *
     * @return array{0: array<string, mixed>, 1: ?string, 2: array<string, mixed>}
     */
    private function splitFirstBilling(array $data): array
    {
        $keys = ['first_billing_policy', 'initial_payment', 'initial_payment_date', 'initial_payment_method', 'initial_payment_reference'];
        $input = array_intersect_key($data, array_flip($keys));
        $data = array_diff_key($data, array_flip($keys));
        $user = Auth::user();

        $policy = $user?->can('services.first-billing') ? ($input['first_billing_policy'] ?? null) : null;
        $payment = $user?->can('payments.create') && ! empty($input['initial_payment'])
            ? $input
            : [];

        return [$data, $policy, $payment];
    }

    public function find(int $id): CustomerService
    {
        return CustomerService::findOrFail($id);
    }

    public function update(CustomerService $service, array $data): CustomerService
    {
        [$data, $policy, $payment] = $this->splitFirstBilling($data);
        $data['updated_by'] = Auth::id();

        return DB::transaction(function () use ($service, $data, $policy, $payment) {
            $wasPending = $service->status === CustomerService::STATUS_PENDING;

            $service->update($this->normalize($data));

            // Layanan pending yang diaktifkan diperlakukan seperti layanan baru.
            if ($wasPending && $service->status === CustomerService::STATUS_ACTIVE && $service->first_billing_policy === null) {
                app(FirstBillingService::class)->apply($service, $policy, $payment);
            }

            return $service->fresh();
        });
    }

    /** Biaya instalasi opsional di form, tapi kolomnya NOT NULL: kosong = 0. */
    private function normalize(array $data): array
    {
        if (array_key_exists('billing_term', $data) && blank($data['billing_term'])) {
            $data['billing_term'] = CustomerService::TERM_PREPAID; // default: bayar di awal
        }

        if (array_key_exists('installation_fee', $data) && $data['installation_fee'] === null) {
            $data['installation_fee'] = 0;
        }

        return $data;
    }

    public function delete(CustomerService $service): bool
    {
        $service->updated_by = Auth::id();
        $service->save();

        return $service->delete();
    }
}
