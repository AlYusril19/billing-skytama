<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAnyCustomerServiceRequest;
use App\Http\Requests\StoreCustomerServiceRequest;
use App\Http\Requests\UpdateCustomerServiceRequest;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Services\CustomerService\CustomerServiceService;
use App\Services\ServicePackage\ServicePackageService;
use Illuminate\Http\Request;

/**
 * Layanan pelanggan.
 *
 * Dua pintu masuk:
 * - Menu "Layanan Pelanggan" (services.*): semua layanan; tambah layanan
 *   dengan MEMILIH customer di form.
 * - Dari customer (customers.services.*): customer sudah TERKUNCI.
 */
class CustomerServiceController extends Controller
{
    public function __construct(
        private CustomerServiceService $customerServiceService,
        private ServicePackageService $servicePackageService,
    ) {}

    /* ------------------------------------------------------------------
     | Menu "Layanan Pelanggan" (semua customer)
     * ------------------------------------------------------------------ */

    public function all(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:'.implode(',', CustomerService::STATUSES)],
            'service_package_id' => ['nullable', 'integer'],
        ]);

        return view('customer-services.all', [
            'services' => $this->customerServiceService->filter($filters),
            'packages' => $this->servicePackageService->getActive(),
        ]);
    }

    public function createAny(Request $request)
    {
        $customers = $this->customerServiceService->customerOptions();

        return view('customer-services.create', [
            'customer' => null,
            'customers' => $customers,
            'selectedCustomerId' => $request->integer('customer_id') ?: null,
            'packages' => $this->servicePackageService->getActive(),
            'service' => new CustomerService(),
        ]);
    }

    public function storeAny(StoreAnyCustomerServiceRequest $request)
    {
        $service = $this->customerServiceService->create($request->validated());

        return redirect()
            ->route('customers.show', $service->customer_id)
            ->with('success', "Layanan {$service->service_number} berhasil ditambahkan.");
    }

    /* ------------------------------------------------------------------
     | Layanan satu customer (customer terkunci)
     * ------------------------------------------------------------------ */

    public function index(Customer $customer)
    {
        return view('customer-services.index', [
            'customer' => $customer,
            'services' => $this->customerServiceService->paginate($customer),
        ]);
    }

    public function create(Customer $customer)
    {
        return view('customer-services.create', [
            'customer' => $customer,
            'customers' => collect(),
            'selectedCustomerId' => $customer->id,
            'packages' => $this->servicePackageService->getActive(),
            'service' => new CustomerService(),
        ]);
    }

    public function store(StoreCustomerServiceRequest $request, Customer $customer)
    {
        $data = $request->validated();
        $data['customer_id'] = $customer->id;

        $service = $this->customerServiceService->create($data);

        return redirect()
            ->route('customers.show', $customer)
            ->with('success', "Layanan {$service->service_number} berhasil ditambahkan.");
    }

    public function edit(Customer $customer, CustomerService $service)
    {
        return view('customer-services.edit', [
            'customer' => $customer,
            'service' => $service,
            'packages' => $this->servicePackageService->getActive(),
        ]);
    }

    public function update(UpdateCustomerServiceRequest $request, Customer $customer, CustomerService $service)
    {
        $this->customerServiceService->update($service, $request->validated());

        return redirect()
            ->route('customers.show', $customer)
            ->with('success', 'Layanan berhasil diperbarui.');
    }

    public function destroy(Customer $customer, CustomerService $service)
    {
        $this->customerServiceService->delete($service);

        return redirect()
            ->route('customers.services.index', $customer)
            ->with('success', 'Layanan berhasil dihapus.');
    }
}
