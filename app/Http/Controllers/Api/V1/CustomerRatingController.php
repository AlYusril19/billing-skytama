<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CustomerRatingResource;
use App\Models\CustomerRating;
use App\Models\CustomerService;
use App\Services\Customer\CustomerService as CustomerDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Rating pelanggan semu 1–10 (hanya baca) untuk aplikasi eksternal, mis. web teknisi.
 * Data dihitung `customers:rate`; pelanggan terarsip tidak pernah ditampilkan.
 */
class CustomerRatingController extends Controller
{
    /**
     * GET /api/v1/customer-ratings — daftar prioritas (skor tertinggi dulu).
     *
     * Query: min_score, max_score, tier, service_status, village, search,
     * customer_ids / customer_codes (dipisah koma, mis. pelanggan terdampak gangguan),
     * raffle_eligible, has_arrears, sort (score_desc|score_asc), with_components, per_page (maks 100).
     */
    public function index(Request $request)
    {
        $data = $request->validate([
            'min_score' => ['nullable', 'integer', 'between:1,10'],
            'max_score' => ['nullable', 'integer', 'between:1,10'],
            'tier' => ['nullable', 'in:'.implode(',', array_keys(CustomerRating::TIERS))],
            'service_status' => ['nullable', 'in:'.CustomerService::STATUS_ACTIVE.','.CustomerService::STATUS_SUSPENDED],
            'village' => ['nullable', 'string', 'max:150'],
            'search' => ['nullable', 'string', 'max:100'],
            'customer_ids' => ['nullable', 'string', 'max:5000', 'regex:/^\d+(,\d+)*$/'],
            'customer_codes' => ['nullable', 'string', 'max:5000'],
            'raffle_eligible' => ['nullable', 'boolean'],
            'has_arrears' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'in:score_desc,score_asc'],
            'with_components' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = $this->baseQuery()
            ->when(isset($data['min_score']), fn ($q) => $q->where('score', '>=', $data['min_score']))
            ->when(isset($data['max_score']), fn ($q) => $q->where('score', '<=', $data['max_score']))
            ->when($data['tier'] ?? null, fn ($q, $tier) => $q->where('tier', $tier))
            ->when($data['service_status'] ?? null, fn ($q, $status) => $q->where('service_status', $status))
            ->when(isset($data['raffle_eligible']), fn ($q) => $q->where('raffle_eligible', $request->boolean('raffle_eligible')))
            ->when(isset($data['has_arrears']), fn ($q) => $request->boolean('has_arrears') ? $q->where('overdue_count', '>', 0) : $q->where('overdue_count', 0))
            ->when($data['customer_ids'] ?? null, fn ($q, $ids) => $q->whereIn('customer_id', array_map('intval', explode(',', $ids))))
            ->when($data['customer_codes'] ?? null, fn ($q, $codes) => $q->whereHas('customer', fn ($c) => $c->whereIn('customer_code', array_filter(array_map('trim', explode(',', $codes))))))
            ->when($data['village'] ?? null, fn ($q, $village) => $q->whereHas('customer', fn ($c) => $c->where('village', $village)))
            ->when($data['search'] ?? null, fn ($q, $search) => $q->whereHas('customer', fn ($c) => $c->search($search)));

        $this->orderByPriority($query, ($data['sort'] ?? 'score_desc') === 'score_asc');

        return CustomerRatingResource::collection($query->paginate($data['per_page'] ?? 25)->withQueryString());
    }

    /**
     * GET /api/v1/customer-ratings/raffle-candidates — kandidat undian.
     *
     * Syarat: layanan aktif, tanpa tagihan lewat jatuh tempo, skor ≥ min_score
     * dan lama langganan ≥ min_tenure_months (default dari config/rating.php).
     */
    public function raffleCandidates(Request $request)
    {
        $data = $request->validate([
            'min_score' => ['nullable', 'integer', 'between:1,10'],
            'min_tenure_months' => ['nullable', 'integer', 'min:0', 'max:600'],
            'village' => ['nullable', 'string', 'max:150'],
            'with_components' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = $this->baseQuery()
            ->where('service_status', CustomerService::STATUS_ACTIVE)
            ->where('overdue_count', 0)
            ->where('score', '>=', $data['min_score'] ?? (int) config('rating.raffle.min_score'))
            ->where('tenure_months', '>=', $data['min_tenure_months'] ?? (int) config('rating.raffle.min_tenure_months'))
            ->when($data['village'] ?? null, fn ($q, $village) => $q->whereHas('customer', fn ($c) => $c->where('village', $village)));

        $this->orderByPriority($query, false);
        $query->orderByDesc('tenure_months');

        return CustomerRatingResource::collection($query->paginate($data['per_page'] ?? 25)->withQueryString());
    }

    /** GET /api/v1/customers/{id | customer_code}/rating — rating satu pelanggan + rincian komponen. */
    public function show(string $customer, CustomerDataService $customers)
    {
        $customer = $customers->findByIdentifier($customer);

        $rating = $this->baseQuery()->where('customer_id', $customer->id)->first();
        abort_if($rating === null, 404, 'Rating pelanggan ini belum dihitung atau pelanggan tidak memenuhi syarat dinilai.');

        return new CustomerRatingResource($rating);
    }

    /** Hanya pelanggan yang tidak terarsip; relasi dimuat sekaligus (tanpa N+1). */
    private function baseQuery(): Builder
    {
        return CustomerRating::query()
            ->whereHas('customer')
            ->with(['customer', 'service.package']);
    }

    private function orderByPriority(Builder $query, bool $ascending): void
    {
        $direction = $ascending ? 'asc' : 'desc';
        $query->orderBy('score', $direction)->orderBy('score_raw', $direction)->orderBy('customer_id');
    }
}
