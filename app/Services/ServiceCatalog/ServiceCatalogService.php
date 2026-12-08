<?php

namespace App\Services\ServiceCatalog;

use App\Models\ServiceCatalog;
use Illuminate\Support\Facades\Auth;

class ServiceCatalogService
{
    public function paginate()
    {
        return ServiceCatalog::withoutMitra()->latest()->paginate(config('app.pagination'));
    }
    public function getActive()
    {
        return ServiceCatalog::where('is_active', true)
            ->withoutMitra()
            ->orderBy('name')
            ->get();
    }
    public function create(array $data): ServiceCatalog
    {
        $data['code'] = $this->generateCode();
        $data['service_type'] = ($data['service_type'] ?? null) ?: ServiceCatalog::TYPE_BROADBAND;
        $data['created_by'] = Auth::id();

        return ServiceCatalog::create($data);
    }

    private function generateCode(): string
    {
        $last = ServiceCatalog::withTrashed()
            ->latest('id')
            ->first();

        $number = $last ? ($last->id + 1) : 1;

        return 'CAT' . str_pad($number, 4, '0', STR_PAD_LEFT);
    }

    public function update(ServiceCatalog $catalog, array $data): bool
    {
        $data['updated_by'] = Auth::id();
        if (blank($data['service_type'] ?? null)) {
            unset($data['service_type']);
        }

        // Jenis katalog menentukan cara tagih & monitoring layanan yang sudah berjalan.
        if (isset($data['service_type']) && $data['service_type'] !== $catalog->service_type
            && \App\Models\CustomerService::query()->whereHas('package', fn ($q) => $q->where('service_catalog_id', $catalog->id))->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'service_type' => 'Jenis layanan tidak bisa diubah karena paket katalog ini sudah dipakai pelanggan. Buat katalog baru.',
            ]);
        }

        return $catalog->update($data);
    }

    public function delete(ServiceCatalog $catalog): bool
    {
        return $catalog->delete();
    }
}