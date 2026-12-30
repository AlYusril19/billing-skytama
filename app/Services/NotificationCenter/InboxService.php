<?php

namespace App\Services\NotificationCenter;

use App\Models\NetworkMonitorEvent;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Live\LiveSummaryService;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Kotak masuk Notification Center milik SATU user: daftar, filter, ringkasan, tandai baca, arsip.
 * Semua query berangkat dari $user->inboxNotifications() sehingga notifikasi user lain tidak
 * pernah terbaca / terubah (anti-IDOR).
 */
class InboxService
{
    /** tab => [label, kategori (null = semua aktif)]. */
    public const TABS = [
        'all' => ['Semua', null],
        'approval' => ['Approval', [UserNotification::CATEGORY_APPROVAL]],
        'comment' => ['Diskusi', [UserNotification::CATEGORY_COMMENT]],
        'mention' => ['Mention', [UserNotification::CATEGORY_MENTION]],
        'activity' => ['Aktivitas', [UserNotification::CATEGORY_ACTIVITY, UserNotification::CATEGORY_SYSTEM]],
        'archived' => ['Riwayat', null],
    ];

    public const PER_PAGE = 20;

    /** Sudah dibaca selama ini → pindah ke Riwayat (perintah notifications:tidy). */
    public const ARCHIVE_READ_AFTER_DAYS = 7;

    /** Kabar aktivitas / sistem yang tidak pernah dibaca selama ini dianggap usang. */
    public const ARCHIVE_UNREAD_AFTER_DAYS = 30;

    public function __construct(private LiveSummaryService $live, private ApprovalSources $sources, private NotificationCenter $center) {}

    /** @return array<string, mixed> */
    public static function filterRules(): array
    {
        return [
            'tab' => ['nullable', 'in:'.implode(',', array_keys(self::TABS))],
            'q' => ['nullable', 'string', 'max:100'],
            'module' => ['nullable', 'in:'.implode(',', array_keys(UserNotification::MODULES))],
            'actor' => ['nullable', 'integer', 'min:1'],
            'read' => ['nullable', 'in:unread,read'],
            'approval' => ['nullable', 'in:'.implode(',', array_keys(UserNotification::APPROVAL_STATUSES))],
            'priority' => ['nullable', 'in:'.implode(',', array_keys(UserNotification::PRIORITIES))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    private function base(User $user): HasMany
    {
        return $user->inboxNotifications();
    }

    /** @param  array<string, mixed>  $filters */
    public function paginate(User $user, array $filters): LengthAwarePaginator
    {
        $tab = $filters['tab'] ?? 'all';
        $query = $this->base($user)->with('actor:id,name,photo');

        $this->applyTab($query, $tab);
        $this->applyFilters($query, $filters);

        $page = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString();
        $this->refreshApprovalStatuses($page->getCollection());
        if ($tab !== 'archived') {
            $page->setCollection($page->getCollection()->whereNull('archived_at')->values());
        }

        return $page;
    }

    /** @param  Builder|HasMany  $query */
    private function applyTab($query, string $tab): void
    {
        if ($tab === 'archived') {
            $query->whereNotNull('archived_at');

            return;
        }

        $query->whereNull('archived_at');
        if ($categories = self::TABS[$tab][1] ?? null) {
            $query->whereIn('category', $categories);
        }
    }

    /**
     * @param  Builder|HasMany  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters($query, array $filters): void
    {
        if (filled($filters['q'] ?? null)) {
            $term = '%'.trim($filters['q']).'%';
            $query->where(fn ($q) => $q->where('title', 'like', $term)
                ->orWhere('body', 'like', $term)
                ->orWhere('reference', 'like', $term)
                ->orWhere('actor_name', 'like', $term));
        }

        $query->when($filters['module'] ?? null, fn ($q, $v) => $q->where('module', $v))
            ->when($filters['actor'] ?? null, fn ($q, $v) => $q->where('actor_id', $v))
            ->when($filters['approval'] ?? null, fn ($q, $v) => $q->where('approval_status', $v))
            ->when($filters['priority'] ?? null, fn ($q, $v) => $q->where('priority', $v))
            ->when(($filters['read'] ?? null) === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->when(($filters['read'] ?? null) === 'read', fn ($q) => $q->whereNotNull('read_at'))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v.' 00:00:00'))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'));
    }

    /**
     * Jumlah per tab: belum dibaca (tab kategori), seluruh arsip (Riwayat).
     *
     * @return array<string, int>
     */
    public function tabCounts(User $user): array
    {
        $unread = $this->base($user)->whereNull('archived_at')->whereNull('read_at')
            ->selectRaw('category, COUNT(*) as total')->groupBy('category')->pluck('total', 'category');

        $counts = [];
        foreach (self::TABS as $tab => [, $categories]) {
            $counts[$tab] = $tab === 'archived'
                ? 0
                : (int) ($categories === null ? $unread->sum() : $unread->only($categories)->sum());
        }
        $counts['archived'] = $this->base($user)->whereNotNull('archived_at')->count();

        return $counts;
    }

    public function unreadCount(User $user): int
    {
        return $this->base($user)->whereNull('archived_at')->whereNull('read_at')->count();
    }

    /** @return array{unread: int, approvals: int, mentions: int, approval_items: array<string, array{count: int, label: string, url: string}>} */
    public function summary(User $user): array
    {
        $approvals = $this->live->approvals($user);

        return [
            'unread' => $this->unreadCount($user),
            'approvals' => array_sum(array_column($approvals, 'count')),
            'mentions' => $this->base($user)->whereNull('archived_at')->whereNull('read_at')
                ->where('category', UserNotification::CATEGORY_MENTION)->count(),
            'approval_items' => array_filter($approvals, fn ($item) => $item['count'] > 0),
        ];
    }

    /** Isi dropdown lonceng: hanya yang belum dibaca atau approval yang masih menunggu. */
    public function latest(User $user, int $limit = 8): Collection
    {
        $query = $this->base($user)->whereNull('archived_at')
            ->where(fn ($q) => $q->whereNull('read_at')->orWhere('approval_status', UserNotification::APPROVAL_PENDING))
            ->with('actor:id,name,photo')
            ->orderByDesc('created_at')->orderByDesc('id')->limit($limit);

        $items = $query->get();
        $this->refreshApprovalStatuses($items);

        // Ada yang ternyata sudah diputuskan → ambil ulang supaya tempatnya terisi notifikasi berikutnya.
        return $items->contains(fn (UserNotification $n) => $n->archived_at !== null) ? $query->get() : $items;
    }

    /** Pengirim yang pernah muncul di kotak masuk user (pilihan filter). */
    public function senders(User $user): Collection
    {
        return $this->base($user)->whereNotNull('actor_id')
            ->selectRaw('actor_id, MAX(actor_name) as actor_name')->groupBy('actor_id')
            ->orderBy('actor_name')->limit(200)->pluck('actor_name', 'actor_id');
    }

    /** Data ringan untuk polling (assets/js/live.js → /live/summary). */
    public function pollPayload(User $user): array
    {
        $latest = $this->base($user)->whereNull('archived_at')->whereNull('read_at')
            ->orderByDesc('id')->first(['id', 'title']);

        return [
            'unread' => $this->unreadCount($user),
            'latest_id' => $latest?->id,
            'latest_title' => $latest?->title,
            'url' => route('inbox.index'),
        ];
    }

    // ── Tindakan (semua dibatasi pada notifikasi milik user) ────────────────

    public function find(User $user, int|string $id): UserNotification
    {
        return $this->base($user)->findOrFail($id);
    }

    public function markRead(UserNotification $notification): void
    {
        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }
    }

    public function markUnread(UserNotification $notification): void
    {
        $notification->forceFill(['read_at' => null])->save();
    }

    /** @return int jumlah yang ditandai */
    public function markAllRead(User $user, ?string $tab = null): int
    {
        $query = $this->base($user)->whereNull('read_at');
        $this->applyTab($query, $tab && $tab !== 'archived' ? $tab : 'all');

        return $query->update(['read_at' => now(), 'updated_at' => now()]);
    }

    /** Arsip = sembunyikan dari kotak masuk. Objek approval & audit di modul asal tidak tersentuh. */
    public function archive(UserNotification $notification): void
    {
        $this->refreshApprovalStatuses(collect([$notification]));

        if ($notification->archived_at !== null) {
            return;
        }
        if (! $notification->canArchive()) {
            throw new DomainException('Approval yang masih menunggu tidak bisa diarsipkan. Tindak dulu di halaman sumbernya.');
        }

        $notification->forceFill(['archived_at' => now(), 'read_at' => $notification->read_at ?? now()])->save();
    }

    public function restore(UserNotification $notification): void
    {
        $notification->forceFill(['archived_at' => null])->save();
    }

    /**
     * Status approval di notifikasi disamakan dengan objek sumber saat ditampilkan (jaga-jaga
     * bila ada perubahan status yang tidak lewat event, mis. pembatalan otomatis).
     *
     * @param  Collection<int, UserNotification>  $items
     */
    public function refreshApprovalStatuses(Collection $items): void
    {
        $approvals = $items->filter(fn (UserNotification $n) => $n->category === UserNotification::CATEGORY_APPROVAL && $n->subject_type);

        foreach ($approvals->groupBy('subject_type') as $type => $group) {
            $source = $this->sources->forModel($type);
            if (! $source) {
                continue;
            }

            $subjects = $source->model()::query()->whereKey($group->pluck('subject_id')->unique()->all())->get()->keyBy('id');
            foreach ($group as $notification) {
                $subject = $subjects->get($notification->subject_id);
                // Objek sumber hilang (mis. permintaan aktivasi ditolak = dihapus) → tidak lagi menunggu.
                $status = $subject ? $source->status($subject) : ($notification->isApprovalPending() ? 'resolved' : $notification->approval_status);

                if ($status !== $notification->approval_status) {
                    $this->center->syncApprovalStatus($type, (int) $notification->subject_id, $status);
                    $notification->refresh();
                }
            }
        }
    }

    /**
     * Rapikan kotak masuk semua user (harian): yang selesai / usang pindah ke Riwayat, tidak dihapus.
     * Memakai updated_at supaya notifikasi yang baru dikembalikan user dari Riwayat tidak langsung terarsip.
     *
     * @return int jumlah yang dipindahkan
     */
    public function tidy(): int
    {
        $before = UserNotification::query()->active()->count();

        // Approval yang objeknya sudah diputuskan / hilang tanpa lewat event.
        UserNotification::query()->active()->where('approval_status', UserNotification::APPROVAL_PENDING)
            ->chunkById(200, fn (Collection $items) => $this->refreshApprovalStatuses($items));

        // Gangguan jaringan yang sudah pulih.
        UserNotification::query()->active()->where('category', UserNotification::CATEGORY_SYSTEM)
            ->where('subject_type', NetworkMonitorEvent::class)->distinct()->pluck('subject_id')
            ->chunk(200)->each(fn (Collection $ids) => $this->center->closeAlerts(
                NetworkMonitorEvent::class,
                NetworkMonitorEvent::query()->whereKey($ids->all())->whereNotNull('ended_at')->pluck('id'),
            ));

        UserNotification::query()->active()
            ->where(fn ($q) => $q->whereNull('approval_status')->orWhere('approval_status', '!=', UserNotification::APPROVAL_PENDING))
            ->where(fn ($q) => $q
                ->where(fn ($read) => $read->whereNotNull('read_at')
                    ->where('updated_at', '<', now()->subDays(self::ARCHIVE_READ_AFTER_DAYS)))
                ->orWhere(fn ($stale) => $stale->whereNull('read_at')
                    ->whereIn('category', [UserNotification::CATEGORY_ACTIVITY, UserNotification::CATEGORY_SYSTEM])
                    ->where('updated_at', '<', now()->subDays(self::ARCHIVE_UNREAD_AFTER_DAYS))))
            ->update(['archived_at' => now(), 'updated_at' => now()]);

        return $before - UserNotification::query()->active()->count();
    }
}
