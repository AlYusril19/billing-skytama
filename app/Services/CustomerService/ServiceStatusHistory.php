<?php

namespace App\Services\CustomerService;

use App\Models\AuditLog;
use App\Models\CustomerService;
use App\Models\NetworkAction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Riwayat perubahan status layanan (aktif / suspend / putus): siapa, kapan, lewat mana.
 *
 * Sumber: audit trail (trait Auditable mencatat setiap update status layanan beserta
 * user yang login). Tidak ada tabel baru. Bila perubahan dijalankan tindakan jaringan
 * MikroTik (sering lewat scheduler = "Sistem"), entri dilengkapi siapa yang mengajukan
 * dan menyetujui tindakan tersebut.
 */
class ServiceStatusHistory
{
    /** Jalur request → keterangan cara perubahan. Dicek berurutan. */
    private const VIA = [
        ['DELETE', '#/customers/\d+$#', 'Arsip customer'],
        ['POST', '#/billings/suspension-review#', 'Review Suspend'],
        ['POST', '#/network/restore-review#', 'Review Restore'],
        ['POST', '#/network/actions#', 'Tindakan jaringan'],
        ['POST', '#/change-package#', 'Ubah paket'],
        ['PUT', '#/customers/\d+/services/\d+$#', 'Edit layanan'],
        ['POST', '#/(customers/\d+/)?services$#', 'Tambah / aktifkan layanan'],
        ['*', '#/api/v1/portal/#', 'Portal pelanggan'],
        ['*', '#/api/#', 'API'],
    ];

    /**
     * @param  Collection<int, CustomerService>|iterable<CustomerService>  $services
     * @return array<int, list<array<string, mixed>>> service_id => entri terbaru dulu
     */
    public function forServices(iterable $services): array
    {
        $services = collect($services)->keyBy('id');
        $ids = $services->keys()->all();
        if ($ids === []) {
            return [];
        }

        $logs = AuditLog::query()
            ->where('auditable_type', CustomerService::class)
            ->whereIn('auditable_id', $ids)
            ->whereIn('event', ['created', 'updated', 'restored'])
            ->orderBy('created_at')->orderBy('id')
            ->get()
            ->filter(fn (AuditLog $log) => $log->event === 'created' || array_key_exists('status', (array) $log->new_values))
            // ID layanan bisa terpakai ulang setelah data transaksi di-reset (audit tetap ada):
            // abaikan catatan yang lebih tua dari layanan ini.
            ->filter(function (AuditLog $log) use ($services) {
                $created = $services[$log->auditable_id]->created_at;

                return $created === null || Carbon::parse($log->created_at)->gte($created->copy()->subSeconds(5));
            });

        // Catatan pendamping di request yang sama (mis. alasan restore, review suspend).
        $siblings = AuditLog::query()
            ->whereIn('url', $logs->pluck('url')->filter()->unique()->all())
            ->whereNotIn('event', ['created', 'updated', 'restored'])
            ->where('created_at', '>=', $logs->min('created_at') ?? now())
            ->get();

        $actions = NetworkAction::with('requester:id,name', 'approver:id,name')
            ->whereIn('customer_service_id', $ids)
            ->where('status', NetworkAction::STATUS_SUCCEEDED)
            ->get()
            ->groupBy('customer_service_id');

        $history = [];
        foreach ($logs as $log) {
            $old = (array) $log->old_values;
            $new = (array) $log->new_values;
            $at = Carbon::parse($log->created_at);
            $to = $new['status'] ?? null;

            $entry = [
                'at' => $at,
                'from' => $log->event === 'created' ? null : ($old['status'] ?? null),
                'to' => $to,
                'actor' => $this->actorLabel($log),
                'actor_type' => $log->actor_type,
                'via' => $log->event === 'created' ? 'Layanan dibuat' : $this->via($log),
                'note' => $this->siblingNote($log, $siblings),
                'network' => null,
            ];

            // Status berubah karena tindakan MikroTik yang berhasil di sekitar waktu ini.
            $action = ($actions[$log->auditable_id] ?? collect())->first(function (NetworkAction $a) use ($at, $to) {
                $done = $a->verified_at ?? $a->finished_at;

                return $done && abs($done->diffInSeconds($at, false)) <= 120
                    && (($a->type === NetworkAction::TYPE_SUSPEND && $to === CustomerService::STATUS_SUSPENDED)
                        || ($a->type === NetworkAction::TYPE_RESTORE && $to === CustomerService::STATUS_ACTIVE));
            });
            if ($action) {
                $entry['network'] = [
                    'id' => $action->id,
                    'requested_by' => $action->requester?->name,
                    'approved_by' => $action->approver?->name,
                    'source' => $action->source,
                    'reason' => $action->reason,
                ];
                $entry['via'] = 'Tindakan jaringan MikroTik #'.$action->id;
                $entry['note'] ??= $action->reason;
            }

            $history[$log->auditable_id][] = $entry;
        }

        return array_map('array_reverse', $history);
    }

    private function actorLabel(AuditLog $log): string
    {
        return match ($log->actor_type) {
            'system' => 'Sistem (otomatis)',
            'api_key' => 'Integrasi (API key)',
            'guest' => 'Tamu',
            default => $log->user_name ?: ('User #'.$log->user_id),
        };
    }

    private function via(AuditLog $log): string
    {
        $path = (string) parse_url((string) $log->url, PHP_URL_PATH);
        foreach (self::VIA as [$method, $pattern, $label]) {
            if (($method === '*' || $method === $log->method) && preg_match($pattern, $path)) {
                return $label;
            }
        }

        return $log->actor_type === 'system' ? 'Proses otomatis' : 'Perubahan data';
    }

    /** Alasan / catatan dari log lain pada request yang sama (selisih ≤ 5 detik, user sama). */
    private function siblingNote(AuditLog $log, Collection $siblings): ?string
    {
        if (! $log->url) {
            return null;
        }

        $match = $siblings->first(fn (AuditLog $s) => $s->url === $log->url
            && $s->user_id === $log->user_id
            && abs(Carbon::parse($s->created_at)->diffInSeconds(Carbon::parse($log->created_at), false)) <= 5
            && filled(((array) $s->new_values)['reason'] ?? ((array) $s->new_values)['note'] ?? null));

        if (! $match) {
            return null;
        }
        $values = (array) $match->new_values;

        return (string) ($values['reason'] ?? $values['note']);
    }
}
