<?php

namespace App\Http\Controllers;

use App\Models\ServicePackage;
use App\Http\Requests\StoreServicePackageRequest;
use Illuminate\Http\Request;
use App\Services\ServicePackage\ServicePackageService;
use App\Services\ServiceCatalog\ServiceCatalogService;

class ServicePackageController extends Controller
{
    // protected ServicePackageService $servicePackageService;

    public function __construct(
        private ServicePackageService $packageService,
        private ServiceCatalogService $catalogService,
    ) {}
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $packages = $this->packageService->paginate();
        // dd($packages->toArray());

        return view(
            'service-packages.index',
            compact('packages')
        );
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $catalogs = $this->catalogService->getActive();

        return view(
            'service-packages.create',
            compact('catalogs')
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreServicePackageRequest $request)
    {
        $this->packageService->create(
            $request->validated()
        );

        return redirect()
            ->route('service-packages.index')
            ->with('success', 'Paket layanan berhasil ditambahkan.');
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
    public function edit(ServicePackage $servicePackage)
    {
        $catalogs = $this->catalogService->getActive();

        return view(
            'service-packages.edit',
            compact('servicePackage', 'catalogs')
        );
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(StoreServicePackageRequest $request, ServicePackage $servicePackage)
    {
        $this->packageService->update(
            $servicePackage,
            $request->validated()
        );

        return redirect()
            ->route('service-packages.index')
            ->with('success', 'Paket layanan berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ServicePackage $servicePackage)
    {
        $this->packageService->delete($servicePackage);

        return redirect()
            ->route('service-packages.index')
            ->with('success', 'Paket layanan berhasil dihapus.');
    }
}
