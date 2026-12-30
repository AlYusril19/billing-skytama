<?php

namespace Tests\Feature;

use App\Events\NotificationCenter\ApprovalRequested;
use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\CollectionAssignment;
use App\Models\CollectionReceipt;
use App\Models\CollectionVisit;
use App\Models\NetworkMonitorEvent;
use App\Models\ReceiptReprintRequest;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Collection\FieldService;
use App\Services\Compensation\CompensationService;
use App\Services\NotificationCenter\NotificationCenter;
use App\Support\Permissions;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Collection\CollectionTestCase;

/**
 * Notification Center: lonceng, halaman, filter, tindakan, hak akses, event setelah commit.
 */
class NotificationCenterTest extends CollectionTestCase
{
    private User $budi;

    private User $operator;

    private CollectionAssignment $task;

    private Billing $billing;

    protected function setUp(): void
    {
        parent::setUp();

        $customer = $this->customerIn('Kalikatir');
        $this->generateBillings($this->nov);
        $this->budi = $this->collector('Budi');
        $this->operator = User::factory()->withBillingRole(Permissions::OPERATOR)->create(['name' => 'Opi']);
        $this->assignments()->assign($this->nov, [$customer->id], $this->budi->id, null, $this->admin);
        // Notifikasi penugasan dari setup (fitur notifikasi HP petugas) tidak ikut dihitung di test ini.
        \App\Models\UserNotification::query()->delete();
        $this->task = CollectionAssignment::active()->sole();
        $this->billing = $this->billingOf($customer, $this->nov);
    }

    private function submitReceipt(float $amount = 100000): void
    {
        $this->actingAs($this->budi)->post(route('collection.my.report', $this->task), [
            'outcome' => 'paid', 'amount' => $amount, 'received_at' => today()->toDateString(),
            'payment_method' => 'cash', 'reason' => 'Sisanya menyusul',
        ])->assertSessionHas('success');
    }

    /** @param  array<string, mixed>  $attrs */
    private function notify(User $user, array $attrs = []): UserNotification
    {
        static $n = 0;
        $n++;
        app(NotificationCenter::class)->send([$user->id], $attrs + [
            'category' => 'activity', 'type' => 'test.event', 'module' => 'system',
            'title' => "Notifikasi uji {$n}", 'dedupe_key' => "test:{$n}",
        ]);

        return UserNotification::where('user_id', $user->id)->latest('id')->firstOrFail();
    }

    // ── Penerima & event setelah commit ──────────────────────────────────

    public function test_receipt_notifies_only_users_who_can_approve_it(): void
    {
        $cashier = User::factory()->withBillingRole(Permissions::CASHIER)->create();
        $outsider = User::factory()->withoutAccess()->create();
        $gudangSuper = User::factory()->withoutAccess()->create(['role' => 'superadmin']);

        $this->submitReceipt();

        $receipt = CollectionReceipt::sole();
        $recipients = UserNotification::where('category', 'approval')->pluck('user_id')->all();
        $this->assertEqualsCanonicalizing([$this->admin->id, $this->operator->id, $gudangSuper->id], $recipients);
        $this->assertNotContains($this->budi->id, $recipients, 'Petugas tidak menerima tugas mengesahkan setorannya sendiri.');
        $this->assertNotContains($cashier->id, $recipients);
        $this->assertNotContains($outsider->id, $recipients);

        $item = UserNotification::where('user_id', $this->admin->id)->sole();
        $this->assertSame('pending', $item->approval_status);
        $this->assertSame('collection', $item->module);
        $this->assertSame($this->billing->invoice_number, $item->reference);
        $this->assertSame('Budi', $item->actor_name);
        $this->assertSame($receipt->getMorphClass(), $item->subject_type);
        $this->assertSame('/kolektif/setoran', $item->url);
    }

    public function test_notification_is_sent_only_after_commit(): void
    {
        DB::transaction(function () {
            app(FieldService::class)->submitReceipt($this->task, $this->budi, [
                'billing_id' => $this->billing->id, 'amount' => 50000, 'received_at' => today()->toDateString(), 'payment_method' => 'cash',
            ]);
            $this->assertSame(1, CollectionReceipt::count());
            $this->assertSame(0, UserNotification::count(), 'Belum ada notifikasi sebelum commit.');
        });

        $this->assertSame(2, UserNotification::count()); // admin + operator
    }

    public function test_failed_transaction_sends_no_notification(): void
    {
        try {
            DB::transaction(function () {
                app(FieldService::class)->submitReceipt($this->task, $this->budi, [
                    'billing_id' => $this->billing->id, 'amount' => 50000, 'received_at' => today()->toDateString(), 'payment_method' => 'cash',
                ]);
                throw new \RuntimeException('gagal di tengah transaksi');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, CollectionReceipt::count());
        $this->assertSame(0, UserNotification::count());

        // Event yang dipicu langsung di dalam transaksi gagal juga dibuang.
        try {
            DB::transaction(function () {
                ApprovalRequested::dispatch('collection_receipt', 999, null);
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame(0, UserNotification::count());
    }

    public function test_decision_updates_status_and_informs_only_the_collector(): void
    {
        $otherAdmin = User::factory()->withBillingRole(Permissions::ADMIN)->create();
        $this->submitReceipt();
        $receipt = CollectionReceipt::sole();

        $this->actingAs($this->admin)->post(route('collection.receipts.approve', $receipt))->assertSessionHas('success');

        $this->assertSame(0, UserNotification::where('category', 'approval')->where('approval_status', 'pending')->count());
        $this->assertSame(3, UserNotification::where('category', 'approval')->where('approval_status', 'approved')->count());

        $info = UserNotification::where('category', 'activity')->sole();
        $this->assertSame($this->budi->id, $info->user_id, 'Kabar keputusan hanya untuk petugas pengaju, bukan semua admin.');
        $this->assertStringContainsString('sudah disahkan', $info->title);
        $this->assertSame(0, UserNotification::where('user_id', $otherAdmin->id)->where('category', 'activity')->count());
    }

    public function test_reprint_request_goes_to_reprint_approvers_only(): void
    {
        $this->submitReceipt(150000);
        $visit = CollectionVisit::sole();
        $this->travel(1)->days();
        $this->actingAs($this->budi)->post(route('receipts.reprint-requests.store'), ['type' => 'kolektif', 'id' => $visit->id, 'reason' => 'Pelanggan minta salinan'])
            ->assertSessionHas('success');

        $request = ReceiptReprintRequest::sole();
        $recipients = UserNotification::where('subject_type', $request->getMorphClass())->pluck('user_id')->all();
        $this->assertSame([$this->admin->id], $recipients, 'Operator tidak punya receipts.reprint.');

        $this->actingAs($this->admin)->post(route('receipts.reprint-requests.reject', $request), ['note' => 'Tidak perlu'])->assertSessionHas('success');
        $info = UserNotification::where('user_id', $this->budi->id)->where('subject_type', $request->getMorphClass())->sole();
        $this->assertSame('rejected', $info->approval_status);
        $this->assertSame('high', $info->priority);
    }

    public function test_compensation_request_and_decision_flow(): void
    {
        $service = $this->billing->customerService;
        $this->actingAs($this->operator);
        [$compensation] = app(CompensationService::class)->create($service, [
            'method' => 'percentage', 'percentage' => 10, 'billing_period_id' => $this->nov->id, 'reason' => 'Gangguan FO',
        ]);

        $task = UserNotification::where('subject_type', $compensation->getMorphClass())->sole();
        $this->assertSame($this->admin->id, $task->user_id, 'Hanya pemilik compensations.approve; operator pengaju tidak.');
        $this->assertSame($compensation->compensation_number, $task->reference);
        $this->assertSame('Opi', $task->actor_name);

        app(CompensationService::class)->approve($compensation, $this->admin->id);
        $this->assertSame('approved', $task->fresh()->approval_status);
        $this->assertStringContainsString('disetujui', UserNotification::where('user_id', $this->operator->id)->sole()->title);
    }

    // ── Lonceng & polling ────────────────────────────────────────────────

    public function test_bell_badge_counts_own_unread_and_dropdown_shows_latest_with_pending_approvals(): void
    {
        $this->submitReceipt();
        foreach (range(1, 9) as $i) {
            $this->notify($this->admin, ['title' => "Info {$i}"]);
        }
        $this->notify($this->operator, ['title' => 'Punya operator']);

        $this->actingAs($this->admin)->get(route('customers.index'))->assertOk()
            ->assertSee('data-inbox-bell', false)
            ->assertSeeInOrder(['data-inbox-count', '>10<'], false);

        $html = $this->get(route('inbox.dropdown'))->assertOk()
            ->assertSee('Approval menunggu tindakan Anda (1)')
            ->assertSee('Setoran petugas menunggu pengesahan')
            ->assertSee('Info 9')
            ->assertDontSee('Punya operator')
            ->assertSee(route('inbox.index'))
            ->getContent();
        $this->assertSame(8, substr_count($html, 'inbox-item'), 'Dropdown memuat 8 notifikasi terbaru.');
        $this->assertStringNotContainsString('Setoran kolektif', $html, 'Notifikasi approval yang lebih lama di luar 8 teratas.');
    }

    public function test_live_summary_carries_inbox_unread_for_polling_fallback(): void
    {
        $this->notify($this->admin, ['title' => 'Satu']);
        $latest = $this->notify($this->admin, ['title' => 'Dua']);

        $this->actingAs($this->admin)->getJson(route('live.summary'))->assertOk()
            ->assertJsonPath('inbox.unread', 2)
            ->assertJsonPath('inbox.latest_id', $latest->id)
            ->assertJsonPath('inbox.latest_title', 'Dua')
            ->assertJsonPath('inbox.url', route('inbox.index'));

        $this->actingAs($this->operator)->getJson(route('live.summary'))->assertJsonPath('inbox.unread', 0);
    }

    // ── Halaman, pagination, filter ──────────────────────────────────────

    public function test_center_paginates_on_server_and_counts_tabs(): void
    {
        foreach (range(1, 23) as $i) {
            $this->notify($this->admin, ['title' => sprintf('Aktivitas %02d', $i)]);
        }
        $this->notify($this->admin, ['category' => 'mention', 'title' => 'Anda disebut']);

        $page1 = $this->actingAs($this->admin)->get(route('inbox.index'))->assertOk()->assertSee('Pusat Notifikasi');
        $this->assertSame(20, substr_count($page1->getContent(), 'class="list-group-item inbox-item'));
        $page1->assertSee('Anda disebut')->assertDontSee('Aktivitas 01');

        $page2 = $this->get(route('inbox.index', ['page' => 2]))->assertOk();
        $this->assertSame(4, substr_count($page2->getContent(), 'class="list-group-item inbox-item'));
        $page2->assertSee('Aktivitas 01');

        $this->get(route('inbox.index', ['tab' => 'mention']))->assertSee('Anda disebut')->assertDontSee('Aktivitas 05');
        $this->get(route('inbox.index', ['tab' => 'activity']))->assertDontSee('Anda disebut');
        $this->get(route('inbox.index', ['tab' => 'bogus']))->assertSessionHasErrors('tab');
    }

    public function test_server_side_filters_and_search(): void
    {
        $this->submitReceipt();
        $this->notify($this->admin, ['title' => 'Kompensasi KMP261100001', 'module' => 'compensations', 'priority' => 'high', 'reference' => 'KMP261100001']);
        $old = $this->notify($this->admin, ['title' => 'Info lama', 'module' => 'network']);
        $old->forceFill(['created_at' => now()->subDays(10), 'read_at' => now()])->save();

        $get = fn (array $q) => $this->actingAs($this->admin)->get(route('inbox.index', $q))->assertOk();

        $get(['q' => $this->billing->invoice_number])->assertSee('Setoran kolektif')->assertDontSee('Info lama');
        $get(['q' => 'KMP2611'])->assertSee('Kompensasi KMP261100001')->assertDontSee('Setoran kolektif');
        $get(['module' => 'network'])->assertSee('Info lama')->assertDontSee('Setoran kolektif');
        $get(['read' => 'unread'])->assertDontSee('Info lama')->assertSee('Setoran kolektif');
        $get(['read' => 'read'])->assertSee('Info lama');
        $get(['approval' => 'pending'])->assertSee('Setoran kolektif')->assertDontSee('Kompensasi KMP');
        $get(['priority' => 'high'])->assertSee('Kompensasi KMP')->assertDontSee('Setoran kolektif');
        $get(['actor' => $this->budi->id])->assertSee('Setoran kolektif')->assertDontSee('Info lama');
        $get(['from' => now()->subDays(11)->toDateString(), 'to' => now()->subDays(9)->toDateString()])
            ->assertSee('Info lama')->assertDontSee('Setoran kolektif');
        $this->get(route('inbox.index', ['from' => '2026-12-10', 'to' => '2026-12-01']))->assertSessionHasErrors('to');
    }

    // ── Tindakan & kepemilikan ───────────────────────────────────────────

    public function test_mark_read_unread_and_mark_all_read(): void
    {
        $a = $this->notify($this->admin);
        $b = $this->notify($this->admin);
        $mine = $this->notify($this->operator);

        $this->actingAs($this->admin)->post(route('inbox.read', $a->id))->assertSessionHas('success');
        $this->assertNotNull($a->fresh()->read_at);
        $this->post(route('inbox.unread', $a->id))->assertSessionHas('success');
        $this->assertNull($a->fresh()->read_at);

        $this->postJson(route('inbox.read-all'))->assertOk()->assertJsonPath('unread', 0);
        $this->assertNotNull($a->fresh()->read_at);
        $this->assertNotNull($b->fresh()->read_at);
        $this->assertNull($mine->fresh()->read_at, 'Tandai semua hanya untuk notifikasi sendiri.');
    }

    public function test_other_users_notifications_are_not_accessible(): void
    {
        $foreign = $this->notify($this->operator, ['title' => 'Rahasia operator', 'url' => route('customers.index')]);

        $this->actingAs($this->admin);
        $this->get(route('inbox.open', $foreign->id))->assertNotFound();
        $this->post(route('inbox.read', $foreign->id))->assertNotFound();
        $this->post(route('inbox.unread', $foreign->id))->assertNotFound();
        $this->post(route('inbox.archive', $foreign->id))->assertNotFound();
        $this->post(route('inbox.restore', $foreign->id))->assertNotFound();
        $this->get(route('inbox.index', ['q' => 'Rahasia']))->assertDontSee('Rahasia operator');

        $fresh = $foreign->fresh();
        $this->assertNull($fresh->read_at);
        $this->assertNull($fresh->archived_at);
    }

    public function test_open_marks_read_and_redirects_to_source_without_granting_access(): void
    {
        $this->submitReceipt();
        $item = UserNotification::where('user_id', $this->admin->id)->sole();

        $this->actingAs($this->admin)->get(route('inbox.open', $item->id))->assertRedirect(route('collection.receipts.index'));
        $this->assertNotNull($item->fresh()->read_at);

        // Notifikasi ke halaman yang tidak boleh dibuka penerima: tetap ditolak modul asal.
        $leak = $this->notify($this->budi, ['url' => route('customers.index'), 'title' => 'Tautan admin']);
        $this->actingAs($this->budi)->get(route('inbox.open', $leak->id))->assertRedirect(route('customers.index'));
        $this->get(route('customers.index'))->assertForbidden();

        // Tautan luar tidak pernah disimpan apa adanya.
        $external = $this->notify($this->admin, ['url' => 'https://evil.example/phish?x=1']);
        $this->assertSame('/phish?x=1', $external->url);
    }

    public function test_pending_approval_survives_read_and_archive_until_decided(): void
    {
        $this->submitReceipt();
        $item = UserNotification::where('user_id', $this->admin->id)->sole();

        $this->actingAs($this->admin)->post(route('inbox.read', $item->id));
        $this->post(route('inbox.archive', $item->id))->assertSessionHas('error');
        $this->assertNull($item->fresh()->archived_at);

        // Badge = belum dibaca (0), approval tetap dihitung dari tabel sumber.
        $this->getJson(route('live.summary'))->assertJsonPath('inbox.unread', 0)->assertJsonPath('items.receipts_pending.count', 1);
        $this->get(route('inbox.index'))->assertSee('Tinjau')->assertSee('Approval menunggu tindakan Anda');
        $this->get(route('inbox.dropdown'))->assertSee('Approval menunggu tindakan Anda (1)');
        $this->assertSame(CollectionReceipt::STATUS_PENDING, CollectionReceipt::sole()->status, 'Membaca notifikasi tidak menyetujui setoran.');

        $this->post(route('collection.receipts.approve', CollectionReceipt::sole()))->assertSessionHas('success');
        $this->assertSame('approved', $item->fresh()->approval_status);

        $this->assertNotNull($item->fresh()->archived_at, 'Sudah diputuskan → otomatis pindah ke Riwayat.');
        $auditBefore = AuditLog::count();
        $this->post(route('inbox.restore', $item->id))->assertSessionHas('success');
        $this->post(route('inbox.archive', $item->id))->assertSessionHas('success');
        $this->assertNotNull($item->fresh()->archived_at);
        $this->assertSame(1, CollectionReceipt::count(), 'Arsip tidak menghapus data sumber.');
        $this->assertSame($auditBefore, AuditLog::count());
        $this->get(route('inbox.index', ['tab' => 'archived']))->assertSee('Setoran kolektif');
        $this->post(route('inbox.restore', $item->id))->assertSessionHas('success');
        $this->assertNull($item->fresh()->archived_at);
    }

    public function test_finished_notifications_leave_the_bell_for_every_approver(): void
    {
        $this->submitReceipt();
        $this->notify($this->admin, ['title' => 'Kabar belum dibaca']);
        $read = $this->notify($this->admin, ['title' => 'Kabar sudah dibaca']);
        $this->actingAs($this->admin)->post(route('inbox.read', $read->id));

        // Lonceng: belum dibaca + approval menunggu. Yang sudah dibaca hanya di Pusat Notifikasi.
        $this->get(route('inbox.dropdown'))->assertSee('Setoran kolektif')->assertSee('Kabar belum dibaca')->assertDontSee('Kabar sudah dibaca');
        $this->get(route('inbox.index'))->assertSee('Kabar sudah dibaca');

        $this->post(route('collection.receipts.approve', CollectionReceipt::sole()))->assertSessionHas('success');

        // Diputuskan satu admin → hilang juga dari lonceng & badge penyetuju lain.
        foreach ([$this->admin, $this->operator] as $user) {
            $this->actingAs($user)->get(route('inbox.dropdown'))->assertDontSee('Setoran kolektif');
            $this->get(route('inbox.index'))->assertDontSee('Setoran kolektif');
            $this->get(route('inbox.index', ['tab' => 'archived']))->assertSee('Setoran kolektif');
        }
        $this->getJson(route('live.summary'))->assertJsonPath('inbox.unread', 0);
        $this->assertNull(UserNotification::where('user_id', $this->budi->id)->sole()->archived_at, 'Kabar ke pengaju tetap sampai dibaca.');
    }

    public function test_approval_decided_without_event_is_dropped_when_bell_opens(): void
    {
        $this->submitReceipt();
        CollectionReceipt::query()->update(['status' => CollectionReceipt::STATUS_REJECTED]);

        $this->actingAs($this->admin)->get(route('inbox.dropdown'))->assertOk()->assertDontSee('Setoran kolektif');
        $this->assertSame(0, UserNotification::where('category', 'approval')->whereNull('archived_at')->count());
    }

    public function test_tidy_moves_finished_and_stale_notifications_to_history(): void
    {
        $age = fn (UserNotification $n, int $days, bool $read) => UserNotification::whereKey($n->id)
            ->update(['created_at' => now()->subDays($days), 'updated_at' => now()->subDays($days), 'read_at' => $read ? now()->subDays($days) : null]);
        $event = fn (bool $ended) => NetworkMonitorEvent::create([
            'kind' => NetworkMonitorEvent::KIND_ROUTER, 'label' => 'R1', 'started_at' => now()->subHour(), 'ended_at' => $ended ? now() : null,
        ]);
        $alert = fn (bool $ended) => $this->notify($this->admin, ['category' => 'system', 'subject_type' => NetworkMonitorEvent::class, 'subject_id' => $event($ended)->id]);

        $age($oldRead = $this->notify($this->admin), 8, true);
        $age($oldUnread = $this->notify($this->admin), 31, false);
        $recovered = $alert(true);

        $age($recentRead = $this->notify($this->admin), 2, true);
        $age($unread = $this->notify($this->admin), 8, false);
        $age($mention = $this->notify($this->admin, ['category' => 'mention']), 60, false);
        $ongoing = $alert(false);
        $this->submitReceipt();
        $pending = UserNotification::where('user_id', $this->admin->id)->where('category', 'approval')->sole();
        $age($pending, 60, true);

        $this->artisan('notifications:tidy')->expectsOutputToContain('3 notifikasi')->assertSuccessful();

        foreach ([$oldRead, $oldUnread, $recovered] as $n) {
            $this->assertNotNull($n->fresh()->archived_at);
        }
        foreach ([$recentRead, $unread, $mention, $ongoing, $pending] as $n) {
            $this->assertNull($n->fresh()->archived_at);
        }

        // Dikembalikan user → tidak langsung diarsipkan lagi malam berikutnya.
        $this->actingAs($this->admin)->post(route('inbox.restore', $oldRead->id));
        $this->artisan('notifications:tidy')->assertSuccessful();
        $this->assertNull($oldRead->fresh()->archived_at);
    }

    public function test_review_button_requires_the_action_permission(): void
    {
        // Notifikasi approval yang (misalnya) tertinggal setelah role user dicabut: tombol Tinjau tidak tampil.
        $this->notify($this->budi, [
            'category' => 'approval', 'title' => 'Setoran uji', 'approval_status' => 'pending',
            'action_permission' => 'collection.approve-payment', 'url' => route('collection.receipts.index'),
        ]);

        $this->actingAs($this->budi)->get(route('inbox.index'))->assertOk()->assertSee('Setoran uji')->assertDontSee('>Tinjau<', false);
    }

    public function test_every_role_can_open_own_center_and_guests_cannot(): void
    {
        foreach ([$this->admin, $this->operator, $this->budi, User::factory()->withBillingRole(Permissions::CASHIER)->create()] as $user) {
            $this->actingAs($user)->get(route('inbox.index'))->assertOk();
            $this->get(route('inbox.dropdown'))->assertOk();
        }

        auth()->logout();
        $this->get(route('inbox.index'))->assertRedirect(route('login'));
    }
}
