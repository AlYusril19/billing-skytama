<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Filter riwayat aktivitas (web & API).
 *
 * Filter: user_id, module, event, actor_type, date_from, date_to (Y-m-d),
 * subject_type + subject_id, search (deskripsi / email login gagal).
 */
class AuditLogQueryService
{
    public function filter(array $filters, int $perPage = 25, bool $loginsOnly = false): LengthAwarePaginator
    {
        return $this->query($filters, $loginsOnly)
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function query(array $filters, bool $loginsOnly = false): Builder
    {
        return AuditLog::query()
            ->when($loginsOnly, fn (Builder $q) => $q->logins())
            ->when($filters['user_id'] ?? null, fn (Builder $q, $id) => $q->where('user_id', $id))
            ->when(! $loginsOnly && ($filters['module'] ?? null), fn (Builder $q) => $q->where('module', $filters['module']))
            ->when($filters['event'] ?? null, fn (Builder $q, $event) => $q->where('event', $event))
            ->when($filters['actor_type'] ?? null, fn (Builder $q, $type) => $q->where('actor_type', $type))
            ->when($filters['date_from'] ?? null, fn (Builder $q, $date) => $q->where('created_at', '>=', $date.' 00:00:00'))
            ->when($filters['date_to'] ?? null, fn (Builder $q, $date) => $q->where('created_at', '<=', $date.' 23:59:59'))
            ->when($filters['subject_type'] ?? null, fn (Builder $q, $type) => $q->where('auditable_type', $type))
            ->when($filters['subject_id'] ?? null, fn (Builder $q, $id) => $q->where('auditable_id', $id))
            ->when($filters['search'] ?? null, function (Builder $q, $search) {
                $q->where(function (Builder $q) use ($search) {
                    $q->where('description', 'like', "%{$search}%")
                        ->orWhere('user_name', 'like', "%{$search}%")
                        ->orWhere('meta', 'like', "%{$search}%");
                });
            });
    }

    /** Aturan validasi filter (dipakai web & API). */
    public static function rules(): array
    {
        return [
            'user_id' => ['nullable', 'integer'],
            'module' => ['nullable', 'string', 'in:'.implode(',', array_keys(AuditLog::MODULES))],
            'event' => ['nullable', 'string', 'max:60'],
            'actor_type' => ['nullable', 'in:user,api_key,system,guest'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'subject_type' => ['nullable', 'string', 'max:120'],
            'subject_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
