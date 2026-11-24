<?php

namespace App\Services\CustomerService;

use App\Models\Customer;
use App\Models\CustomerService;
use Illuminate\Support\Facades\Auth;

class CustomerServiceService
{
    public function paginate(?Customer $customer = null)
    {
        return CustomerService::with([
            'customer',
            'package.catalog',
        ])
            ->when($customer, function ($query) use ($customer) {
                $query->where('customer_id', $customer->id);
            })
            ->latest()
            ->paginate(config('app.pagination'));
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