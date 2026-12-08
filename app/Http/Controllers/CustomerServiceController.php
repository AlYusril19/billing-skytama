<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAnyCustomerServiceRequest;
use App\Http\Requests\StoreCustomerServiceRequest;
use App\Http\Requests\UpdateCustomerServiceRequest;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\ServicePackageChange;
use App\Services\Billing\BillingCycleService;
use App\Services\CustomerService\CustomerServiceService;
use App\Services\CustomerService\PackageChangeService;
use App\Services\CustomerService\ServiceStatusHistory;
use App\Services\ServicePackage\ServicePackageService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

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
            'service' => new CustomerService,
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
        $services = $this->customerServiceService->paginate($customer);
        $services->getCollection()->loadMissing('updater:id,name');

        return view('customer-services.index', [
            'customer' => $customer,
            'services' => $services,
            'statusHistory' => app(ServiceStatusHistory::class)->forServices($services->getCollection()),
        ]);
    }

    public function create(Customer $customer)
    {
        if ($redirect = $this->redirectIfHasService($customer)) {
            return $redirect;
        }

        return view('customer-services.create', [
            'customer' => $customer,
            'customers' => collect(),
            'selectedCustomerId' => $customer->id,
            'packages' => $this->servicePackageService->getActive(),
            'service' => new CustomerService,
        ]);
    }

    public function store(StoreCustomerServiceRequest $request, Customer $customer)
    {
        if ($redirect = $this->redirectIfHasService($customer)) {
            return $redirect;
        }

        $data = $request->validated();
        $data['customer_id'] = $customer->id;

        $service = $this->customerServiceService->create($data);

        return redirect()
            ->route('customers.show', $customer)
            ->with('success', "Layanan {$service->service_number} berhasil ditambahkan.");
    }

    public function edit(Customer $customer, CustomerService $service)
    {
        if ($redirect = $this->redirectIfMitra($service)) {
            return $redirect;
        }

        return view('customer-services.edit', [
            'customer' => $customer,
            'service' => $service,
            'packages' => $this->servicePackageService->getActive(),
        ]);
    }

    /* ------------------------------------------------------------------
     | Ubah paket (upgrade / downgrade)
     * ------------------------------------------------------------------ */

    public function changePackage(Customer $customer, CustomerService $service, PackageChangeService $changes)
    {
        if ($redirect = $this->redirectIfMitra($service)) {
            return $redirect;
        }

        return view('customer-services.change-package', [
            'customer' => $customer,
            'service' => $service->load('package'),
            'packages' => $this->servicePackageService->getActive(),
            'scheduled' => $changes->scheduled($service),
            'history' => $changes->history($service),
            'prorateEnabled' => app(BillingCycleService::class)->prorateEnabled(),
        ]);
    }

    public function previewPackageChange(Request $request, Customer $customer, CustomerService $service, PackageChangeService $changes)
    {
        $data = $request->validate(PackageChangeService::rules());

        try {
            return response()->json(['data' => $changes->preview($service, $data)]);
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
        }
    }

    public function storePackageChange(Request $request, Customer $customer, CustomerService $service, PackageChangeService $changes)
    {
        $change = $changes->change($service, $request->validate(PackageChangeService::rules()));

        $message = $change->isScheduled()
            ? "{$change->directionLabel()} ke {$change->to_package_name} dijadwalkan mulai {$change->effective_date->format('d/m/Y')}."
            : "{$change->directionLabel()} ke {$change->to_package_name} berlaku mulai {$change->effective_date->format('d/m/Y')}.";

        $adjusted = collect($change->billing_adjustments ?? [])
            ->map(fn ($a) => $a['invoice_number'].' Rp '.number_format($a['before'], 0, ',', '.').' → Rp '.number_format($a['after'], 0, ',', '.'));
        if ($adjusted->isNotEmpty()) {
            $message .= ' Tagihan disesuaikan: '.$adjusted->implode(', ').'.';
        }
        if ($service->isNetworkMapped()) {
            $message .= ' Ubah profile PPPoE di router sesuai paket baru.';
        }

        return redirect()->route('customers.services.change-package', [$customer, $service])->with('success', $message);
    }

    public function cancelPackageChange(Customer $customer, CustomerService $service, ServicePackageChange $change, PackageChangeService $changes)
    {
        abort_unless($change->customer_service_id === $service->id, 404);
        $changes->cancel($change);

        return redirect()->route('customers.services.change-package', [$customer, $service])
            ->with('success', "Jadwal {$change->directionLabel()} ke {$change->to_package_name} dibatalkan.");
    }

    /** Aturan 1 customer 1 layanan: arahkan ke layanan yang sudah ada. */
    private function redirectIfHasService(Customer $customer)
    {
        $existing = $customer->service()->first();

        return $existing
            ? redirect()->route('customers.show', $customer)->with('error',
                "Customer ini sudah memiliki layanan {$existing->service_number}. Satu customer hanya satu layanan: gunakan Ubah Paket, atau aktifkan kembali layanan yang diputus.")
            : null;
    }

    public function update(UpdateCustomerServiceRequest $request, Customer $customer, CustomerService $service)
    {
        if ($redirect = $this->redirectIfMitra($service)) {
            return $redirect;
        }

        $this->customerServiceService->update($service, $request->validated());

        return redirect()
            ->route('customers.show', $customer)
            ->with('success', 'Layanan berhasil diperbarui.');
    }

    /** Layanan mitra reseller dikelola di menu Mitra Reseller. */
    private function redirectIfMitra(CustomerService $service)
    {
        return $service->isMitra()
            ? redirect()->route('mitras.show', $service)->with('info', 'Layanan mitra reseller dikelola di menu Mitra Reseller.')
            : null;
    }

    public function destroy(Customer $customer, CustomerService $service)
    {
        $this->customerServiceService->delete($service);

        return redirect()
            ->route('customers.services.index', $customer)
            ->with('success', 'Layanan berhasil dihapus.');
    }
}
