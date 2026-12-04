<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\CollectionAssignment;
use App\Models\Comment;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Chat\ChatFileCipher;
use App\Services\Chat\ChatImageCompressor;
use App\Services\Chat\ChatService;
use App\Services\Discussion\CommentService;
use App\Support\Permissions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Collection\CollectionTestCase;

/**
 * Diskusi (komentar + @mention) pada objek bisnis dan chat privat 1-on-1.
 */
class DiscussionAndChatTest extends CollectionTestCase
{
    private User $budi;

    private User $operator;

    private User $cashier;

    private CollectionAssignment $task;

    private Billing $billing;

    protected function setUp(): void
    {
        parent::setUp();

        $customer = $this->customerIn('Kalikatir');
        $this->generateBillings($this->nov);
        $this->budi = $this->collector('Budi');
        $this->operator = User::factory()->withBillingRole(Permissions::OPERATOR)->create(['name' => 'Opi']);
        $this->cashier = User::factory()->withBillingRole(Permissions::CASHIER)->create(['name' => 'Kasi']);
        $this->assignments()->assign($this->nov, [$customer->id], $this->budi->id, null, $this->admin);
        // Notifikasi penugasan dari setup (fitur notifikasi HP petugas) tidak ikut dihitung di test ini.
        \App\Models\UserNotification::query()->delete();
        $this->task = CollectionAssignment::active()->sole();
        $this->billing = $this->billingOf($customer, $this->nov);
    }

    // ── Komentar ─────────────────────────────────────────────────────────

    public function test_billing_page_shows_discussion_and_comment_with_mention_notifies_mentioned_user(): void
    {
        $this->actingAs($this->operator)->get(route('billings.show', $this->billing))
            ->assertOk()->assertSee('Diskusi &amp; evaluasi tagihan', false);

        $this->actingAs($this->operator)->post(route('comments.store', ['tagihan', $this->billing->id]), [
            'body' => 'Tolong cek lagi @Budi, pelanggan bilang sudah bayar.',
            'mentions' => [$this->budi->id],
            'return_to' => '/billings/'.$this->billing->id,
        ])->assertRedirect()->assertSessionHas('success');

        $comment = Comment::sole();
        $this->assertSame([$this->budi->id], $comment->mentions->pluck('id')->all());
        $mention = UserNotification::where('user_id', $this->budi->id)->sole();
        $this->assertSame('mention', $mention->category);
        $this->assertStringContainsString('#komentar-'.$comment->id, $mention->url);
        // Penulis tidak menerima notifikasi atas komentarnya sendiri.
        $this->assertSame(0, UserNotification::where('user_id', $this->operator->id)->count());
        $this->assertTrue(AuditLog::where('event', 'comment.created')->exists());

        // Kolektor yang ditugasi tagihan ini boleh membuka diskusinya lewat link notifikasi.
        $this->actingAs($this->budi)->get(route('comments.show', ['tagihan', $this->billing->id]))
            ->assertOk()->assertSee('<span class="comment-mention">@Budi</span>', false);
    }

    public function test_reply_notifies_previous_participants_with_comment_category(): void
    {
        $service = app(CommentService::class);
        $service->post($this->admin, $this->billing, 'Catatan awal admin.');
        $service->post($this->operator, $this->billing, 'Sudah saya cek.');

        $this->assertSame('comment', UserNotification::where('user_id', $this->admin->id)->sole()->category);
        // Kolektor pemilik tugas ikut diberi tahu (komentar pertama + balasan, dedupe per komentar).
        $this->assertSame(2, UserNotification::where('user_id', $this->budi->id)->where('category', 'comment')->count());
        $this->assertSame(0, UserNotification::where('user_id', $this->cashier->id)->count());
    }

    public function test_users_who_cannot_view_the_object_cannot_read_write_or_list_mentions(): void
    {
        $otherCollector = $this->collector('Sari');
        foreach ([$this->cashier, $otherCollector] as $user) {
            $this->actingAs($user)->get(route('comments.show', ['tagihan', $this->billing->id]))->assertForbidden();
            $this->actingAs($user)->post(route('comments.store', ['tagihan', $this->billing->id]), ['body' => 'Halo'])->assertForbidden();
            $this->actingAs($user)->getJson(route('comments.mentionable', ['penugasan', $this->task->id]))->assertForbidden();
        }
        // Panel diskusi tidak muncul di halaman yang tidak boleh dibuka, dan tipe tidak dikenal = 404.
        $this->actingAs($this->admin)->get('/komentar/rahasia/1')->assertNotFound();
        $this->assertSame(0, Comment::count());
    }

    public function test_mentioning_a_user_without_access_is_rejected(): void
    {
        $this->actingAs($this->operator)->from('/billings/'.$this->billing->id)
            ->post(route('comments.store', ['tagihan', $this->billing->id]), [
                'body' => '@Kasi tolong lihat', 'mentions' => [$this->cashier->id],
            ])->assertSessionHasErrors('body');

        $this->assertSame(0, Comment::count());
        $this->assertSame(0, UserNotification::count());
    }

    public function test_mention_autocomplete_lists_only_users_who_can_view(): void
    {
        $names = collect($this->actingAs($this->admin)->getJson(route('comments.mentionable', ['penugasan', $this->task->id]))
            ->assertOk()->json('users'))->pluck('name');

        $this->assertContains('Budi', $names);
        $this->assertNotContains('Kasi', $names);
        $this->assertNotContains('Opi', $names); // operator tidak punya collection.view
    }

    public function test_collector_can_discuss_own_assignment(): void
    {
        $this->actingAs($this->budi)->get(route('collection.my.show', $this->task))->assertOk()->assertSee('Diskusi &amp; evaluasi penugasan', false);
        $this->actingAs($this->budi)->post(route('comments.store', ['penugasan', $this->task->id]), [
            'body' => 'Pelanggan minta ditagih tanggal 10, @'.$this->admin->name, 'mentions' => [$this->admin->id],
        ])->assertRedirect();

        $this->assertSame('mention', UserNotification::where('user_id', $this->admin->id)->sole()->category);
    }

    public function test_only_author_can_delete_and_body_is_escaped(): void
    {
        $comment = app(CommentService::class)->post($this->operator, $this->billing, '<script>alert(1)</script>');

        $this->actingAs($this->admin)->get(route('comments.show', ['tagihan', $this->billing->id]))
            ->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);

        $this->actingAs($this->admin)->delete(route('comments.destroy', $comment))->assertSessionHas('error');
        $this->assertFalse($comment->fresh()->trashed());

        $this->actingAs($this->cashier)->delete(route('comments.destroy', $comment))->assertNotFound();

        $this->actingAs($this->operator)->delete(route('comments.destroy', $comment))->assertSessionHas('success');
        $this->assertTrue($comment->fresh()->trashed());
    }

    public function test_failed_transaction_sends_no_comment_notification(): void
    {
        try {
            DB::transaction(function () {
                app(CommentService::class)->post($this->operator, $this->billing, 'Batal @Budi', [$this->budi->id]);
                throw new \RuntimeException('gagal');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, Comment::count());
        $this->assertSame(0, UserNotification::count());
    }

    // ── Chat privat ──────────────────────────────────────────────────────

    public function test_private_chat_flow_with_read_marks_and_unread_badge(): void
    {
        $this->actingAs($this->operator)->post(route('chat.start', $this->budi->id))->assertRedirect();
        $conv = ChatConversation::sole();

        $sent = $this->actingAs($this->operator)->postJson(route('chat.send', $conv->id), ['body' => 'Halo Budi <b>'])
            ->assertOk()->json('message');
        $this->assertTrue($sent['mine']);

        // Lawan bicara melihat badge belum dibaca di ringkasan live.
        $this->actingAs($this->budi)->getJson(route('live.summary'))->assertOk()
            ->assertJsonPath('chat.unread', 1)->assertJsonPath('chat.latest_from', 'Opi');

        // Membuka percakapan menandai dibaca; isi di-escape.
        $this->actingAs($this->budi)->get(route('chat.show', $conv->id))
            ->assertOk()->assertSee('Halo Budi &lt;b&gt;', false);
        $this->actingAs($this->budi)->getJson(route('live.summary'))->assertJsonPath('chat.unread', 0);

        // Pengirim melihat tanda "dibaca" lewat polling.
        $this->actingAs($this->operator)->getJson(route('chat.poll', [$conv->id, 'after' => $sent['id']]))
            ->assertOk()->assertJsonCount(0, 'messages')->assertJsonPath('read_up_to', $sent['id']);

        // Balasan muncul di polling pengirim.
        $this->actingAs($this->budi)->postJson(route('chat.send', $conv->id), ['body' => 'Siap'])->assertOk();
        $this->actingAs($this->operator)->getJson(route('chat.poll', [$conv->id, 'after' => $sent['id']]))
            ->assertJsonPath('messages.0.body', 'Siap')->assertJsonPath('messages.0.mine', false);

        // Membuka lagi percakapan yang sama tidak membuat percakapan baru.
        $this->actingAs($this->budi)->post(route('chat.start', $this->operator->id));
        $this->assertSame(1, ChatConversation::count());
    }

    public function test_chat_is_unreadable_by_anyone_else_including_superadmin(): void
    {
        $conv = ChatConversation::create(['user_one_id' => min($this->operator->id, $this->budi->id), 'user_two_id' => max($this->operator->id, $this->budi->id)]);
        $conv->messages()->create(['sender_id' => $this->operator->id, 'body' => 'Rahasia']);
        $super = User::factory()->withBillingRole(Permissions::SUPERADMIN)->create();

        foreach ([$this->admin, $super, $this->cashier] as $outsider) {
            $this->actingAs($outsider)->get(route('chat.show', $conv->id))->assertNotFound();
            $this->actingAs($outsider)->getJson(route('chat.poll', $conv->id))->assertNotFound();
            $this->actingAs($outsider)->postJson(route('chat.send', $conv->id), ['body' => 'Nyusup'])->assertNotFound();
            $this->actingAs($outsider)->get(route('chat.index'))->assertOk()->assertDontSee('Rahasia');
        }
        $this->assertSame(1, ChatMessage::count());
        $this->assertNull(ChatMessage::sole()->read_at);
        $this->assertFalse(AuditLog::where('description', 'like', '%Rahasia%')->exists());
    }

    public function test_cannot_chat_with_self_or_users_without_billing_access(): void
    {
        $noAccess = User::factory()->withoutAccess()->create(['name' => 'Tamu']);

        $this->actingAs($this->operator)->post(route('chat.start', $this->operator->id))->assertSessionHas('error');
        $this->actingAs($this->operator)->post(route('chat.start', $noAccess->id))->assertSessionHas('error');
        $this->assertSame(0, ChatConversation::count());

        $names = collect($this->actingAs($this->operator)->getJson(route('chat.users', ['q' => 'a']))->json('users'))->pluck('name');
        $this->assertNotContains('Tamu', $names);
        $this->assertNotContains('Opi', $names);
    }

    // ── Gambar di chat ───────────────────────────────────────────────────

    /** Foto "berat" (noise acak, sulit dikompres) agar kompresi benar-benar diuji. */
    private function noisyPhoto(int $w = 900, int $h = 700): UploadedFile
    {
        $img = imagecreatetruecolor($w, $h);
        for ($y = 0; $y < $h; $y += 2) {
            for ($x = 0; $x < $w; $x += 2) {
                imagefilledrectangle($img, $x, $y, $x + 1, $y + 1, mt_rand(0, 0xFFFFFF));
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'chatimg').'.png';
        imagepng($img, $path, 0);

        return new UploadedFile($path, 'foto-hp.png', 'image/png', null, true);
    }

    private function conversation(): ChatConversation
    {
        return ChatConversation::create(['user_one_id' => min($this->operator->id, $this->budi->id), 'user_two_id' => max($this->operator->id, $this->budi->id)]);
    }

    public function test_image_is_compressed_to_at_most_250kb_and_only_participants_can_open_it(): void
    {
        Storage::fake(ChatService::IMAGE_DISK);
        $conv = $this->conversation();
        $photo = $this->noisyPhoto();
        $this->assertGreaterThan(ChatImageCompressor::MAX_BYTES, $photo->getSize());

        // Gambar tanpa teks boleh.
        $sent = $this->actingAs($this->operator)->post(route('chat.send', $conv->id), ['image' => $photo], ['Accept' => 'application/json'])
            ->assertOk()->json('message');
        $this->assertNull($sent['body']);
        $this->assertNotNull($sent['image']['url']);

        $message = ChatMessage::sole();
        Storage::disk(ChatService::IMAGE_DISK)->assertExists($message->image_path);
        $stored = Storage::disk(ChatService::IMAGE_DISK)->get($message->image_path);
        // File di disk (terenkripsi) pun tetap ≤ 250 KB.
        $this->assertLessThanOrEqual(ChatImageCompressor::MAX_BYTES, strlen($stored));
        $this->assertSame(strlen($stored), $message->image_size + ChatFileCipher::OVERHEAD);
        $this->assertLessThanOrEqual(ChatImageCompressor::MAX_BYTES, strlen($this->get($sent['image']['url'])->getContent()));
        $this->assertLessThanOrEqual(ChatImageCompressor::MAX_SIDE, max($message->image_width, $message->image_height));
        $this->assertStringStartsWith('chat-images/', $message->image_path);

        $this->actingAs($this->budi)->get($sent['image']['url'])->assertOk();
        $this->actingAs($this->operator)->get($sent['image']['url'])->assertOk();
        $super = User::factory()->withBillingRole(Permissions::SUPERADMIN)->create();
        foreach ([$this->admin, $super] as $outsider) {
            $this->actingAs($outsider)->get($sent['image']['url'])->assertNotFound();
        }

        // Daftar percakapan menampilkan "Foto" untuk pesan bergambar.
        $this->actingAs($this->budi)->get(route('chat.index'))->assertOk()->assertSee('Foto');
    }

    public function test_small_image_is_still_reencoded_and_not_enlarged(): void
    {
        Storage::fake(ChatService::IMAGE_DISK);
        $conv = $this->conversation();

        $this->actingAs($this->operator)->post(route('chat.send', $conv->id), [
            'body' => 'Nota', 'image' => UploadedFile::fake()->image('nota.jpg', 40, 30),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('message.body', 'Nota');

        $message = ChatMessage::sole();
        $this->assertSame([40, 30], [$message->image_width, $message->image_height]);
        $this->assertMatchesRegularExpression('/\.(webp|jpg)$/', $message->image_path);
    }

    public function test_non_image_or_empty_message_is_rejected(): void
    {
        Storage::fake(ChatService::IMAGE_DISK);
        $conv = $this->conversation();

        $this->actingAs($this->operator)->postJson(route('chat.send', $conv->id), [
            'image' => UploadedFile::fake()->create('virus.pdf', 10, 'application/pdf'),
        ])->assertUnprocessable()->assertJsonValidationErrors('image');
        // Berekstensi gambar tetapi isinya bukan gambar → ditolak.
        $this->actingAs($this->operator)->postJson(route('chat.send', $conv->id), [
            'image' => UploadedFile::fake()->createWithContent('palsu.jpg', 'bukan gambar'),
        ])->assertStatus(422);
        $this->actingAs($this->operator)->postJson(route('chat.send', $conv->id), ['body' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors('body');

        $this->assertSame(0, ChatMessage::count());
        $this->assertSame([], Storage::disk(ChatService::IMAGE_DISK)->allFiles());
    }

    // ── Keamanan & status online ─────────────────────────────────────────

    public function test_message_text_and_image_are_encrypted_at_rest(): void
    {
        Storage::fake(ChatService::IMAGE_DISK);
        $conv = $this->conversation();

        $sent = $this->actingAs($this->operator)->post(route('chat.send', $conv->id), [
            'body' => 'PIN brankas 4321', 'image' => UploadedFile::fake()->image('nota.jpg', 60, 40),
        ], ['Accept' => 'application/json'])->assertOk()->json('message');

        // Isi di database & file di disk tidak terbaca tanpa APP_KEY.
        $raw = DB::table('chat_messages')->value('body');
        $this->assertStringNotContainsString('4321', $raw);
        $this->assertSame('PIN brankas 4321', ChatMessage::sole()->body);
        $file = Storage::disk(ChatService::IMAGE_DISK)->get(ChatMessage::sole()->image_path);
        $this->assertStringNotContainsString('WEBP', $file);
        $this->assertStringNotContainsString('JFIF', $file);

        // Peserta menerima gambar asli (terdekripsi) tanpa cache.
        $response = $this->actingAs($this->budi)->get($sent['image']['url'])->assertOk();
        $this->assertMatchesRegularExpression('/^(RIFF....WEBP|\xFF\xD8)/s', $response->getContent());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_chat_pages_are_not_cached_and_hide_referrer(): void
    {
        $conv = $this->conversation();

        foreach ([route('chat.index'), route('chat.show', $conv->id), route('chat.poll', $conv->id)] as $url) {
            $response = $this->actingAs($this->operator)->get($url)->assertOk();
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        }
    }

    public function test_deactivated_user_can_no_longer_read_own_chat(): void
    {
        $conv = $this->conversation();
        $conv->messages()->create(['sender_id' => $this->budi->id, 'body' => 'Rahasia lama']);
        $this->operator->forceFill(['status' => 'nonaktif'])->save();

        $response = $this->actingAs($this->operator)->get(route('chat.show', $conv->id));
        $this->assertFalse($response->isOk());
        $this->assertStringNotContainsString('Rahasia lama', (string) $response->getContent());
        $this->assertFalse($this->actingAs($this->operator)->getJson(route('chat.poll', $conv->id))->isOk());
    }

    public function test_presence_is_tracked_and_shown_in_chat_profile(): void
    {
        $conv = $this->conversation();

        // Request apa pun mencatat "terakhir terlihat" (maks. 1x per menit per session).
        $this->actingAs($this->budi)->get(route('collection.my.index'));
        $this->assertNotNull($this->budi->fresh()->last_seen_at);

        $this->actingAs($this->operator)->get(route('chat.show', $conv->id))
            ->assertOk()->assertSee('data-chat-presence', false)->assertSee('Online');
        $this->actingAs($this->operator)->getJson(route('chat.poll', $conv->id))
            ->assertJsonPath('presence.online', true)->assertJsonPath('presence.label', 'Online');

        $this->budi->forceFill(['last_seen_at' => now()->subMinutes(25)])->save();
        $this->actingAs($this->operator)->getJson(route('chat.poll', $conv->id))
            ->assertJsonPath('presence.online', false)->assertJsonPath('presence.label', 'Aktif 25 menit lalu');

        $this->budi->forceFill(['last_seen_at' => null])->save();
        $this->actingAs($this->operator)->getJson(route('chat.poll', $conv->id))
            ->assertJsonPath('presence.label', 'Belum pernah aktif');
    }

    // ── Balas, data tertaut, pesan suara ─────────────────────────────────

    public function test_reply_quotes_the_original_message_within_the_same_conversation_only(): void
    {
        $conv = $this->conversation();
        $original = $conv->messages()->create(['sender_id' => $this->budi->id, 'body' => 'Pelanggan minta keringanan denda']);

        $this->actingAs($this->operator)->postJson(route('chat.send', $conv->id), ['body' => 'Oke, saya cek', 'reply_to' => $original->id])
            ->assertOk()
            ->assertJsonPath('message.reply.id', $original->id)
            ->assertJsonPath('message.reply.mine', false)
            ->assertJsonPath('message.reply.snippet', 'Pelanggan minta keringanan denda');

        // Membalas pesan dari percakapan lain ditolak (tidak membocorkan isinya).
        $other = ChatConversation::create(['user_one_id' => min($this->admin->id, $this->cashier->id), 'user_two_id' => max($this->admin->id, $this->cashier->id)]);
        $foreign = $other->messages()->create(['sender_id' => $this->admin->id, 'body' => 'Rahasia lain']);
        $this->actingAs($this->operator)->postJson(route('chat.send', $conv->id), ['body' => 'coba', 'reply_to' => $foreign->id])
            ->assertStatus(422)->assertJsonMissing(['snippet' => 'Rahasia lain']);

        $this->actingAs($this->budi)->get(route('chat.show', $conv->id))
            ->assertOk()->assertSee('data-jump="'.$original->id.'"', false);
    }

    public function test_message_can_link_the_billing_under_evaluation(): void
    {
        $conv = $this->conversation();

        // Tombol "Bahas via chat" di halaman tagihan membawa konteks ke chat.
        $this->actingAs($this->operator)->get(route('billings.show', $this->billing))
            ->assertSee('ref=tagihan%3A'.$this->billing->id, false);
        $this->actingAs($this->operator)->get(route('chat.index', ['ref' => 'tagihan:'.$this->billing->id]))
            ->assertOk()->assertSee('Pilih rekan untuk membahas', false);
        $this->actingAs($this->operator)->post(route('chat.start', [$this->budi->id, 'ref' => 'tagihan:'.$this->billing->id]))
            ->assertRedirect(route('chat.show', [$conv->id, 'ref' => 'tagihan:'.$this->billing->id]));
        $this->actingAs($this->operator)->get(route('chat.show', [$conv->id, 'ref' => 'tagihan:'.$this->billing->id]))
            ->assertOk()->assertSee('name="ref_id" value="'.$this->billing->id.'"', false);

        $sent = $this->actingAs($this->operator)->postJson(route('chat.send', $conv->id), [
            'body' => 'Tolong evaluasi tagihan ini', 'ref_type' => 'tagihan', 'ref_id' => $this->billing->id,
        ])->assertOk()->json('message');
        $this->assertTrue($sent['ref']['accessible']);
        $this->assertSame('Tagihan '.$this->billing->invoice_number, $sent['ref']['label']);

        // Kolektor yang ditugasi tagihan ini juga boleh melihat ringkasannya; balasannya membawa topik.
        $this->actingAs($this->budi)->getJson(route('chat.poll', $conv->id))
            ->assertJsonPath('messages.0.ref.accessible', true);
        $this->actingAs($this->budi)->postJson(route('chat.send', $conv->id), ['body' => 'Sudah ditagih', 'reply_to' => $sent['id']])
            ->assertJsonPath('message.reply.ref_label', 'Tagihan '.$this->billing->invoice_number);
    }

    public function test_linked_data_is_hidden_from_a_recipient_without_access_and_sender_needs_access(): void
    {
        $conv = ChatConversation::create(['user_one_id' => min($this->operator->id, $this->cashier->id), 'user_two_id' => max($this->operator->id, $this->cashier->id)]);
        $this->actingAs($this->operator)->postJson(route('chat.send', $conv->id), [
            'body' => 'Lihat ini', 'ref_type' => 'tagihan', 'ref_id' => $this->billing->id,
        ])->assertOk();

        // Kasir tidak berhak melihat tagihan: hanya jenisnya, tanpa nomor / pelanggan / nominal.
        $json = $this->actingAs($this->cashier)->getJson(route('chat.poll', $conv->id))
            ->assertJsonPath('messages.0.ref.accessible', false)->assertJsonPath('messages.0.ref.summary', []);
        $this->assertStringNotContainsString($this->billing->invoice_number, $json->getContent());
        $this->actingAs($this->cashier)->get(route('chat.show', $conv->id))->assertOk()
            ->assertDontSee($this->billing->invoice_number);

        // Kasir juga tidak bisa menautkan tagihan yang tidak boleh ia lihat.
        $this->actingAs($this->cashier)->postJson(route('chat.send', $conv->id), [
            'body' => 'x', 'ref_type' => 'tagihan', 'ref_id' => $this->billing->id,
        ])->assertStatus(422);
        $this->actingAs($this->cashier)->get(route('chat.index', ['ref' => 'tagihan:'.$this->billing->id]))
            ->assertOk()->assertDontSee('Pilih rekan untuk membahas');
    }

    /** Rekaman WebM tiruan (header EBML asli + isi acak) sebesar $bytes. */
    private function voiceFile(int $bytes, string $magic = "\x1A\x45\xDF\xA3"): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('pesan-suara.webm', $magic.random_bytes($bytes - strlen($magic)));
    }

    public function test_voice_note_is_stored_encrypted_and_playable_only_by_participants(): void
    {
        Storage::fake(ChatService::IMAGE_DISK);
        $conv = $this->conversation();

        // 30 detik Opus 16 kbps ≈ 60 KB.
        $sent = $this->actingAs($this->operator)->post(route('chat.send', $conv->id), [
            'voice' => $this->voiceFile(60_000), 'voice_duration' => 30,
        ], ['Accept' => 'application/json'])->assertOk()->json('message');
        $this->assertSame(30, $sent['voice']['duration']);
        $this->assertNull($sent['body']);

        $message = ChatMessage::sole();
        $this->assertSame('audio/webm', $message->voice_mime);
        $this->assertSame(60_000, $message->voice_size);
        $this->assertStringStartsNotWith("\x1A\x45\xDF\xA3", Storage::disk(ChatService::IMAGE_DISK)->get($message->voice_path));

        $audio = $this->actingAs($this->budi)->get($sent['voice']['url'])->assertOk()->assertHeader('Content-Type', 'audio/webm');
        $this->assertStringStartsWith("\x1A\x45\xDF\xA3", $audio->getContent());
        $this->assertStringContainsString('no-store', $audio->headers->get('Cache-Control'));
        $this->actingAs($this->admin)->get($sent['voice']['url'])->assertNotFound();

        $this->actingAs($this->budi)->get(route('chat.index'))->assertSee('Pesan suara 00:30');
    }

    public function test_uncompressed_fake_or_too_long_voice_notes_are_rejected(): void
    {
        Storage::fake(ChatService::IMAGE_DISK);
        $conv = $this->conversation();
        $send = fn (array $data) => $this->actingAs($this->operator)->post(route('chat.send', $conv->id), $data, ['Accept' => 'application/json']);

        $send(['voice' => $this->voiceFile(600_000), 'voice_duration' => 5])->assertStatus(422); // 960 kbps: bengkak
        $send(['voice' => $this->voiceFile(20_000, 'MZ'), 'voice_duration' => 10])->assertStatus(422); // bukan audio
        $send(['voice' => $this->voiceFile(20_000), 'voice_duration' => 301])->assertUnprocessable()->assertJsonValidationErrors('voice_duration');
        $send(['voice' => $this->voiceFile(20_000)])->assertUnprocessable()->assertJsonValidationErrors('voice_duration');
        $send(['voice' => $this->voiceFile(20_000), 'image' => UploadedFile::fake()->image('a.jpg', 10, 10), 'voice_duration' => 5])->assertStatus(422);

        $this->assertSame(0, ChatMessage::count());
        $this->assertSame([], Storage::disk(ChatService::IMAGE_DISK)->allFiles());
    }
}
