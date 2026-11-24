<?php

namespace App\Services\Customer;

use App\Helpers\CodeGenerator;
use App\Models\Customer;
use App\Models\CustomerService as CustomerServiceModel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CustomerService
{
    public function create(array $data): Customer
    {
        return DB::transaction(function () use ($data) {

            $data['customer_code'] = CodeGenerator::customerCode();
            $data['created_by'] = Auth::id();
            // $data['updated_by'] = Auth::id();

            return Customer::create($data);

        });
    }

    public function getActive()
    {
        return Customer::where('status', true)
            ->orderBy('name')
            ->get();
    }

    public function update(Customer $customer, array $data): Customer
    {
        return DB::transaction(function () use ($customer, $data) {

            $data['updated_by'] = Auth::id();

            $customer->update($data);

            return $customer->fresh();

        });
    }

    /**
     * Arsipkan customer (soft delete).
     *
     * - Semua layanan yang belum berhenti diputus (status terminated),
     *   sehingga tidak ikut generate billing berikutnya.
     * - Billing & payment TIDAK dihapus: tetap tercatat untuk laporan
     *   keuangan, histori tunggakan, dan data blacklist.
     */
    public function delete(Customer $customer): void
    {
        DB::transaction(function () use ($customer) {

            $customer->services()
                ->where('status', '!=', CustomerServiceModel::STATUS_TERMINATED)
                ->update([
                    'status' => CustomerServiceModel::STATUS_TERMINATED,
                    'updated_by' => Auth::id(),
                ]);

            $customer->updated_by = Auth::id();
            $customer->save();

            $customer->delete();

        });
    }

    /**
     * Pulihkan customer dari arsip.
     *
     * Layanan tetap berstatus terminated; pengaktifan kembali layanan
     * dilakukan secara sadar melalui menu layanan customer.
     */
    public function restore(Customer $customer): Customer
    {
        return DB::transaction(function () use ($customer) {

            $customer->restore();

            $customer->updated_by = Auth::id();
            $customer->save();

            return $customer->fresh();

        });
    }

    public function paginate()
    {
        return Customer::latest()->paginate(config('app.pagination'));
    }

    /**
     * Pencarian customer dengan filter (dipakai oleh API).
     *
     * Filter: search, status, include_archived, per_page (maks 100).
     */
    public function filter(array $filters)
    {
        $perPage = min(
            max((int) ($filters['per_page'] ?? config('app.pagination')), 1),
            100
        );

        return Customer::query()
            ->when(
                ! empty($filters['include_archived']),
                fn ($query) => $query->withTrashed()
            )
            ->search($filters['search'] ?? null)
            ->status($filters['status'] ?? null)
            ->with('services.package')
            ->withCount([
                'billings as unpaid_billings_count' => fn ($query) => $query->where('status', 'unpaid'),
            ])
            ->latest()
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Cari customer berdasarkan ID numerik atau customer_code (CUS000001).
     */
    public function findByIdentifier(string $identifier, bool $withArchived = false): Customer
    {
        return Customer::query()
            ->when($withArchived, fn ($query) => $query->withTrashed())
            ->where(function ($query) use ($identifier) {
                $query->where('customer_code', $identifier);

                if (ctype_digit($identifier)) {
                    $query->orWhere('id', (int) $identifier);
                }
            })
            ->firstOrFail();
    }

    /**
     * Data halaman detail customer: layanan, ringkasan piutang, billing terakhir.
     *
     * @return array{customer: Customer, outstanding: float, overdue: float, unpaidCount: int, recentBillings: \Illuminate\Support\Collection}
     */
    public function detail(Customer $customer): array
    {
        $customer->load(['services' => fn ($q) => $q->with('package')->orderBy('id'), 'creator', 'updater']);

        $unpaid = $customer->billings()
            ->unpaid()
            ->withSum('payments', 'amount')
            ->get();

        return [
            'customer' => $customer,
            'outstanding' => $unpaid->sum(fn ($billing) => $billing->outstandingAmount()),
            'overdue' => $unpaid->filter->isOverdue()->sum(fn ($billing) => $billing->outstandingAmount()),
            'unpaidCount' => $unpaid->count(),
            'recentBillings' => $customer->billings()
                ->withSum('payments', 'amount')
                ->latest('due_date')
                ->limit(6)
                ->get(),
        ];
    }

    public function paginateArchived(?string $search = null)
    {
        return Customer::onlyTrashed()
            ->search($search)
            ->withCount([
                'billings as unpaid_billings_count' => function ($query) {
                    $query->where('status', 'unpaid');
                },
            ])
            ->latest('deleted_at')
            ->paginate(config('app.pagination'))
            ->withQueryString();
    }
}
