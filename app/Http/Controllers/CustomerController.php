<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Models\Customer;
use App\Services\Customer\CustomerStatsService;
use App\Services\Customer\CustomerService;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function __construct(
        protected CustomerService $customerService
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:'.implode(',', array_keys(Customer::STATUSES))],
            'village' => ['nullable', 'string', 'max:150'],
            'package' => $this->customerService::PACKAGE_FILTER_RULES,
        ]);

        // Tombol "Kembali" di halaman aksi customer kembali ke tabel dengan filter yang sama.
        $request->session()->put('customers.list_url', $request->fullUrl());

        return view('customers.index', [
            'customers' => $this->customerService->filter($filters),
            'statuses' => Customer::STATUSES,
            'villages' => app(CustomerStatsService::class)->villageOptions(),
            'catalogs' => $this->customerService->packageOptions(),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('customers.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreCustomerRequest $request)
    {
        $this->customerService->create(
            $request->validated()
        );

        return redirect()
            ->route('customers.index')
            ->with('success', 'Customer berhasil ditambahkan.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Customer $customer)
    {
        if ($redirect = $this->redirectIfMitra($customer)) {
            return $redirect;
        }

        return view('customers.show', $this->customerService->detail($customer));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Customer $customer)
    {
        if ($redirect = $this->redirectIfMitra($customer)) {
            return $redirect;
        }

        return view('customers.edit', compact('customer'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(
        UpdateCustomerRequest $request,
        Customer $customer
    ) {
        $this->customerService->update(
            $customer,
            $request->validated()
        );

        return redirect()
            ->route('customers.index')
            ->with('success', 'Customer berhasil diperbarui.');
    }

    /** Data mitra reseller dikelola di menu Mitra Reseller, bukan menu Pelanggan. */
    private function redirectIfMitra(Customer $customer)
    {
        if (! $customer->is_mitra) {
            return null;
        }

        $service = $customer->services()->first();

        return $service
            ? redirect()->route('mitras.show', $service)->with('info', 'Mitra reseller dikelola di menu Mitra Reseller.')
            : redirect()->route('mitras.index');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Customer $customer)
    {
        $this->customerService->delete($customer);

        return redirect()
            ->route('customers.index')
            ->with('success', 'Customer berhasil diarsipkan. Seluruh layanannya telah diputus.');
    }

    /**
     * Daftar customer yang diarsipkan.
     */
    public function archived(Request $request)
    {
        $customers = $this->customerService->paginateArchived(
            $request->input('search')
        );

        return view('customers.archived', compact('customers'));
    }

    /**
     * Pulihkan customer dari arsip.
     */
    public function restore(Customer $customer)
    {
        $this->customerService->restore($customer);

        return redirect()
            ->route('customers.archived')
            ->with('success', 'Customer berhasil dipulihkan. Aktifkan kembali layanannya melalui menu layanan.');
    }
}
