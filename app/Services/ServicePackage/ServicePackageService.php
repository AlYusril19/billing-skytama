<?php

namespace App\Services\ServicePackage;

use App\Models\ServicePackage;
use Illuminate\Support\Facades\Auth;

class ServicePackageService
{
    public function paginate()
    {
        return ServicePackage::with('catalog')
            ->withoutMitra()
            ->latest()
            ->paginate(config('app.pagination'));
    }

    public function getActive()
    {
        return ServicePackage::with('catalog')->where('is_active', true)
            ->withoutMitra()
            ->orderBy('name')
            ->get();
    }
    
    private function generateCode(): string
    {
        $last = ServicePackage::withTrashed()
            ->latest('id')
            ->first();

        $number = $last ? $last->id + 1 : 1;

        return 'PKG' . str_pad($number, 4, '0', STR_PAD_LEFT);
    }

    public function create(array $data): ServicePackage
    {
        $data['package_code'] = $this->generateCode();
        $data['created_by'] = Auth::id();
        $data['is_active'] ??= true; // ikuti pilihan status di form; default aktif

        return ServicePackage::create($data);
    }
    public function find(int $id): ServicePackage
    {
        return ServicePackage::findOrFail($id);
    }

    public function update(ServicePackage $package, array $data): ServicePackage
    {
        $data['updated_by'] = Auth::id();

        $package->update($data);

        return $package;
    }

    public function delete(ServicePackage $servicePackage): void
    {
        $servicePackage->delete();
    }
}