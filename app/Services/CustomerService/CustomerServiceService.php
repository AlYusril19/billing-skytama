<?php

namespace App\Services\CustomerService;

use App\Models\Customer;
use App\Models\CustomerService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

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
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('customer_code', 'like', "%{$search}%"))))
            ->latest()
            ->paginate(config('app.pagination'))
            ->withQueryString();
    }

    /** Pilihan customer untuk form tambah layanan (tanpa customer arsip). */
    public function customerOptions(): Collection
    {
        return Customer::query()
            ->orderBy('name')
            ->get(['id', 'customer_code', 'name', 'village', 'status']);
    }

    public function generateServiceNumber(): string
    {
        $last = CustomerService::withTrashed()
            ->latest('id')
            ->first();

        $number = $last ? $last->id + 1 : 1;

        return 'SVC' . str_pad($number, 6, '0', STR_PAD_LEFT);
    }

    public function create(array $data): CustomerService
    {
        $data['service_number'] = $this->generateServiceNumber();
        $data['created_by'] = Auth::id();
        $data['updated_by'] = Auth::id();

        return CustomerService::create($data);
    }

    public function find(int $id): CustomerService
    {
        return CustomerService::findOrFail($id);
    }

    public function update(CustomerService $service, array $data): CustomerService
    {
        $data['updated_by'] = Auth::id();

        $service->update($data);

        return $service->fresh();
    }

    public function delete(CustomerService $service): bool
    {
        $service->updated_by = Auth::id();
        $service->save();

        return $service->delete();
    }
}
