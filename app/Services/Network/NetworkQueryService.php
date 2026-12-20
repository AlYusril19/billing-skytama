<?php

namespace App\Services\Network;

use App\Models\CustomerService;
use App\Models\NetworkAction;
use App\Models\NetworkRouter;
use App\Models\ServiceConnection;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** Query untuk halaman & API jaringan (dashboard, pemetaan, tindakan). */
class NetworkQueryService
{
    public const MAPPING_STATES = [
        'mapped' => 'Sudah dipetakan',
        'unmapped' => 'Belum dipetakan',
        'missing' => 'Secret tidak ditemukan',
        'online' => 'Online',
        'offline' => 'Offline',
        'isolated' => 'Terisolir',
    ];

    /** @return array<string, int> */
    public function dashboardStats(): array
    {
        $routers = NetworkRouter::query()->where('is_active', true);

        return [
            'routers' => (clone $routers)->count(),
            'routers_online' => (clone $routers)->where('last_status', NetworkRouter::STATUS_ONLINE)->count(),
            'routers_offline' => (clone $routers)->where('last_status', NetworkRouter::STATUS_OFFLINE)->count(),
            'mapped' => ServiceConnection::whereNotNull('network_router_id')->whereNotNull('pppoe_username')->count(),
            'online' => ServiceConnection::whereNotNull('network_router_id')->where('ppp_online', true)->count(),
            'missing' => ServiceConnection::whereNotNull('network_router_id')->where('secret_exists', false)->count(),
            'unmapped' => app(NetworkSyncService::class)->unmappedServicesCount(),
            'pending_approval' => NetworkAction::where('status', NetworkAction::STATUS_PENDING_APPROVAL)->count(),
            'in_progress' => NetworkAction::whereIn('status', [NetworkAction::STATUS_APPROVED, NetworkAction::STATUS_RUNNING])->count(),
            'failed_24h' => NetworkAction::where('status', NetworkAction::STATUS_FAILED)->where('updated_at', '>=', now()->subDay())->count(),
        ];
    }

    public static function actionRules(): array
    {
        return [
            'status' => ['nullable', Rule::in(array_keys(NetworkAction::STATUSES))],
            'type' => ['nullable', Rule::in(array_keys(NetworkAction::TYPES))],
            'router_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function actions(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        return NetworkAction::query()
            ->with(['service.customer' => fn ($q) => $q->withTrashed(), 'router', 'requester', 'approver'])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['router_id'] ?? null, fn ($q, $id) => $q->where('network_router_id', $id))
            ->when($filters['search'] ?? null, function ($q, $search) {
                $q->where(fn ($q) => $q
                    ->where('pppoe_username', 'like', "%{$search}%")
                    ->orWhereHas('service', fn ($q) => $q->where('service_number', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($q) => $q->withTrashed()->nameLike($search))));
            })
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** Kunci query daftar Pemetaan PPPoE yang dibawa ke halaman Petakan/Atur IP lalu dipulihkan setelah simpan. */
    public const MAPPING_RETURN_KEYS = ['search', 'state', 'router_id', 'status', 'per_page', 'page'];

    /**
     * Filter & halaman daftar pemetaan dari query/input, hanya kunci yang dikenal dan nilai skalar pendek,
     * supaya setelah memetakan pengguna kembali ke daftar yang sama (filter tidak hilang).
     *
     * @return array<string, string>
     */
    public static function mappingReturnQuery(mixed $input): array
    {
        if (! is_array($input)) {
            return [];
        }

        return collect($input)->only(self::MAPPING_RETURN_KEYS)
            ->filter(fn ($value) => is_scalar($value) && $value !== '' && mb_strlen((string) $value) <= 100)
            ->map(fn ($value) => (string) $value)
            ->all();
    }

    public static function mappingRules(): array
    {
        return [
            'state' => ['nullable', Rule::in(array_keys(self::MAPPING_STATES))],
            'router_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(CustomerService::STATUSES)],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /** Daftar layanan beserta pemetaan & status jaringannya. */
    public function mappings(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        return $this->mappingsQuery($filters)
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Layanan berikutnya untuk tombol "Simpan & petakan berikutnya": layanan PPPoE (bukan dedicated/mitra)
     * pada filter daftar yang sama, setelah layanan ini menurut urutan daftar (lalu dari awal).
     * Tanpa filter Jaringan, yang dicari layanan yang belum dipetakan.
     */
    public function nextToMap(array $filters, CustomerService $current): ?CustomerService
    {
        $filters['state'] = ($filters['state'] ?? null) ?: 'unmapped';
        $query = fn () => $this->mappingsQuery($filters)->whereKeyNot($current->getKey());

        foreach ([fn () => $query()->where('id', '>', $current->getKey()), $query] as $candidates) {
            foreach ($candidates()->lazyById(100) as $service) {
                if (! $service->isDedicated()) {
                    return $service;
                }
            }
        }

        return null;
    }

    private function mappingsQuery(array $filters): Builder
    {
        $mapped = fn ($q) => $q->whereNotNull('network_router_id')->whereNotNull('pppoe_username');

        return CustomerService::query()
            ->with(['customer', 'package.catalog', 'connection.router'])
            ->whereHas('customer')
            ->when(
                $filters['status'] ?? null,
                fn ($q, $status) => $q->where('status', $status),
                fn ($q) => $q->whereIn('status', [CustomerService::STATUS_ACTIVE, CustomerService::STATUS_SUSPENDED, CustomerService::STATUS_PENDING])
            )
            ->when($filters['router_id'] ?? null, fn ($q, $id) => $q->whereHas('connection', fn ($q) => $q->where('network_router_id', $id)))
            ->when($filters['state'] ?? null, function ($q, $state) use ($mapped) {
                match ($state) {
                    'mapped' => $q->whereHas('connection', $mapped),
                    'unmapped' => $q->whereDoesntHave('connection', $mapped),
                    'missing' => $q->whereHas('connection', fn ($q) => $mapped($q)->where('secret_exists', false)),
                    'online' => $q->whereHas('connection', fn ($q) => $mapped($q)->where('ppp_online', true)),
                    'offline' => $q->whereHas('connection', fn ($q) => $mapped($q)->where('ppp_online', false)),
                    'isolated' => $q->whereHas('connection', fn ($q) => $mapped($q)->where(fn ($q) => $q
                        ->where('secret_disabled', true)
                        ->orWhereHas('router', fn ($r) => $r->whereNotNull('isolation_profile')
                            ->whereColumn('network_routers.isolation_profile', 'service_connections.secret_profile')))),
                    default => null,
                };
            })
            ->when($filters['search'] ?? null, function ($q, $search) {
                $q->where(fn ($q) => $q
                    ->where('service_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($q) => $q->nameLike($search)->orWhere('customer_code', 'like', "%{$search}%"))
                    ->orWhereHas('connection', fn ($q) => $q->where('pppoe_username', 'like', "%{$search}%")
                        ->orWhere('ip_address', 'like', "%{$search}%")));
            });
    }
}
