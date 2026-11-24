<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Http\Requests\StoreServiceCatalogRequest;
use App\Http\Requests\UpdateServiceCatalogRequest;
use App\Models\ServiceCatalog;
use App\Services\ServiceCatalog\ServiceCatalogService;
use Illuminate\Auth\Events\Validated;

class ServiceCatalogController extends Controller
{
    protected ServiceCatalogService $serviceCatalogService;
    public function __construct(ServiceCatalogService $serviceCatalogService)
    {
        $this->serviceCatalogService = $serviceCatalogService;
    }
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $catalogs = $this->serviceCatalogService->paginate();

        return view(
            'service-catalogs.index',
            compact('catalogs')
        );
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $catalogs = $this->serviceCatalogService->getActive();

        return view(
            'service-packages.create',
            compact('catalogs')
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreServiceCatalogRequest $request)
    {
        $this->serviceCatalogService->create(
            $request->validated()
        );

        return redirect()
            ->route('service-catalogs.index')
            ->with('success', 'Katalog layanan berhasil ditambahkan.');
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
    public function edit(ServiceCatalog $serviceCatalog)
    {
        return view(
            'service-catalogs.edit',
            compact('serviceCatalog')
        );
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateServiceCatalogRequest $request, ServiceCatalog $serviceCatalog)
    {
        $this->serviceCatalogService->update(
            $serviceCatalog,
            $request->validated()
        );

        return redirect()
            ->route('service-catalogs.index')
            ->with('success', 'Katalog layanan berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ServiceCatalog $serviceCatalog)
    {
        $this->serviceCatalogService->delete($serviceCatalog);

        return redirect()
            ->route('service-catalogs.index')
            ->with('success', 'Katalog layanan berhasil dihapus.');
    }
}
