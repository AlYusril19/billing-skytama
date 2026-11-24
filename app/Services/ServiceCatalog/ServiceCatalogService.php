<?php

namespace App\Services\ServiceCatalog;

use App\Models\ServiceCatalog;
use Illuminate\Support\Facades\Auth;

class ServiceCatalogService
{
    public function paginate()
    {
        return ServiceCatalog::latest()->paginate(config('app.pagination'));
    }
    public function getActive()
    {
        return ServiceCatalog::where('is_active', true)
            ->orderBy('name')
            ->get();
    }
    public function create(array $data): ServiceCatalog
    {
        $data['code'] = $this->generateCode();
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

        return $catalog->update($data);
    }

    public function delete(ServiceCatalog $catalog): bool
    {
        return $catalog->delete();
    }
}