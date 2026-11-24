<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustomerServiceRequest;
use App\Http\Requests\UpdateCustomerServiceRequest;
use Illuminate\Http\Request;
use App\Services\CustomerService\CustomerServiceService;
use App\Services\Customer\CustomerService as CustomerMasterService;
use App\Services\ServiceCatalog\ServiceCatalogService;
use App\Services\ServicePackage\ServicePackageService;
use App\Models\Customer;
use App\Models\CustomerService;

class CustomerServiceController extends Controller
{
    // protected CustomerServiceService $customerServiceService;

    public function __construct(
        private CustomerServiceService $customerServiceService,
        private CustomerMasterService $customerMasterService,
        private ServicePackageService $servicePackageService,
    ) {}
    /**
     * Display a listing of the resource.
     */
    public function index(Customer $customer)
    {
        $services = $this->customerServiceService->paginate($customer);

        return view(
            'customer-services.index',
            compact('customer','services')
        );
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Customer $customer)
    {
        $packages = $this->servicePackageService->getActive();

        return view(
            'customer-services.create',
            [
                'customer' => $customer,
                'packages' => $packages,
                'service' => new CustomerService(),
            ]
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreCustomerServiceRequest $request, Customer $customer)
    {
        $data = $request->validated();

        $data['customer_id'] = $customer->id;

        $this->customerServiceService->create($data);

        return redirect()
            ->route('customers.services.index', $customer)
            ->with('success', 'Layanan berhasil ditambahkan.');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Customer $customer, CustomerService $service)
    {
        $packages = $this->servicePackageService->getActive();

        return view('customer-services.edit', [
            'customer' => $customer,
            'service' => $service,
            'packages' => $packages,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateCustomerServiceRequest $request, Customer $customer, CustomerService $service)
    {
        $data = $request->validated();

        $this->customerServiceService->update($service, $data);

        return redirect()
            ->route('customers.services.index', $customer)
            ->with('success', 'Layanan berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Customer $customer, CustomerService $service)
    {
        $this->customerServiceService->delete($service);

        return redirect()
            ->route('customers.services.index', $customer)
            ->with('success', 'Layanan berhasil dihapus.');
    }
}
