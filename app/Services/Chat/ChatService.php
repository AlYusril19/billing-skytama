<?php

namespace App\Services\Chat;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\User;
use App\Services\Discussion\CommentSubjects;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Chat privat 1-on-1 antar user Billing.
 *
 * Privasi: setiap akses melewati ChatConversation::forUser($user) sehingga hanya dua peserta
 * yang bisa membaca. Tidak ada pengecualian untuk admin/superadmin dan isi pesan tidak masuk
 * audit_logs. Pembaruan lewat polling (tanpa WebSocket).
 */
class ChatService
{
    /** Disk privat (storage/app/private): gambar hanya lewat route yang mengecek peserta. */
    public const IMAGE_DISK = 'local';

    /** Cache ringkasan data tertaut selama satu request (service terdaftar `scoped`). */
    private array $references = [];

    public function __construct(
        private ChatImageCompressor $compressor,
        private ChatFileCipher $cipher,
        private ChatVoiceNote $voice,
        private CommentSubjects $subjects,
    ) {}

    /** User yang boleh diajak chat: aktif dan punya akses Billing. */
    public function canChatWith(User $me, User $other): bool
    {
        return $me->id !== $other->id
            && $other->isActive()
            && $other->hasBillingAccess();
    }

    /** @return Collection<int, User> */
    public function searchUsers(User $me, string $q = '', int $limit = 10): Collection
    {
        abort_unless($this->canUse($me), 403, 'Akun Anda tidak bisa memakai chat.');

        $q = trim($q);

        return User::query()->with('roles:id,name')->active()->whereKeyNot($me->id)
            ->when($q !== '', fn ($w) => $w->where('name', 'like', '%'.$q.'%'))
            ->orderBy('name')->limit($limit * 3)->get()
            ->filter(fn (User $u) => $u->hasBillingAccess())->take($limit)->values();
    }

    public function conversationWith(User $me, User $other): ChatConversation
    {
        abort_unless($this->canUse($me), 403, 'Akun Anda tidak bisa memakai chat.');

        if (! $this->canChatWith($me, $other)) {
            throw new DomainException('User ini tidak bisa diajak chat.');
        }

        [$one, $two] = $me->id < $other->id ? [$me->id, $other->id] : [$other->id, $me->id];

        return ChatConversation::firstOrCreate(['user_one_id' => $one, 'user_two_id' => $two]);
    }

    /** Percakapan milik user (404 bila bukan peserta — tidak membocorkan keberadaan). */
    public function find(User $me, int $id): ChatConversation
    {
        abort_unless($this->canUse($me), 403, 'Akun Anda tidak bisa memakai chat.');

        // kolom kerja ikut dimuat untuk popup profil rekan di header chat (<x-profil-rekan>)
        return ChatConversation::forUser($me)->with('userOne:id,name,photo,email,nohp,role,status,last_seen_at', 'userTwo:id,name,photo,email,nohp,role,status,last_seen_at', 'userOne.roles:id,name', 'userTwo.roles:id,name')->findOrFail($id);
    }

    /**
     * Daftar percakapan user, terbaru dulu, dengan pesan terakhir & jumlah belum dibaca.
     *
     * @return Collection<int, array{conversation: ChatConversation, other: ?User, last: ?ChatMessage, unread: int}>
     */
    public function inbox(User $me): Collection
    {
        abort_unless($this->canUse($me), 403, 'Akun Anda tidak bisa memakai chat.');

        $conversations = ChatConversation::forUser($me)->whereNotNull('last_message_at')
            ->with('userOne:id,name,photo,last_seen_at', 'userTwo:id,name,photo,last_seen_at')
            ->orderByDesc('last_message_at')->limit(100)->get();

        $ids = $conversations->pluck('id');
        $unread = ChatMessage::whereIn('conversation_id', $ids)->where('sender_id', '!=', $me->id)->whereNull('read_at')
            ->selectRaw('conversation_id, COUNT(*) as total')->groupBy('conversation_id')->pluck('total', 'conversation_id');
        $lastIds = ChatMessage::whereIn('conversation_id', $ids)->selectRaw('MAX(id) as id')->groupBy('conversation_id')->pluck('id');
        $last = ChatMessage::whereIn('id', $lastIds)->get()->keyBy('conversation_id');

        return $conversations->map(fn (ChatConversation $c) => [
            'conversation' => $c,
            'other' => $c->other($me),
            'last' => $last->get($c->id),
            'unread' => (int) ($unread[$c->id] ?? 0),
        ]);
    }

    /**
     * Pesan setelah $afterId (polling) atau 50 terakhir; pesan masuk ditandai dibaca.
     *
     * @return Collection<int, ChatMessage>
     */
    public function messages(ChatConversation $conversation, User $me, int $afterId = 0): Collection
    {
        abort_unless($conversation->hasParticipant($me), 404);

        $query = $conversation->messages()->with('replyTo');
        $messages = $afterId > 0
            ? $query->where('id', '>', $afterId)->orderBy('id')->limit(200)->get()
            : $query->orderByDesc('id')->limit(50)->get()->reverse()->values();

        $conversation->messages()->where('sender_id', '!=', $me->id)->whereNull('read_at')
            ->where('id', '<=', (int) ($messages->max('id') ?? 0))
            ->update(['read_at' => now(), 'updated_at' => now()]);

        return $messages;
    }

    /**
     * Kirim pesan: teks dan/atau satu lampiran (gambar ATAU pesan suara), opsional membalas
     * pesan lain ($options['reply_to']) dan menautkan data yang dibahas ($options['ref'] =
     * [kunci CommentSubjects, id]).
     *
     * - Gambar dikompres ulang (<= 250 KB, EXIF dibuang); pesan suara diperiksa (format, durasi,
     *   bitrate). Keduanya dienkripsi di disk privat dan dihapus lagi bila transaksi gagal.
     * - Balasan hanya ke pesan di percakapan yang sama.
     * - Data hanya boleh ditautkan oleh pengirim yang berhak melihatnya; penerima tanpa hak
     *   hanya melihat jenisnya, bukan isinya.
     *
     * @param  array{reply_to?: ?int, ref?: ?array{0: string, 1: int}, voice?: ?UploadedFile, voice_duration?: ?int}  $options
     */
    public function send(ChatConversation $conversation, User $me, ?string $body, ?UploadedFile $image = null, array $options = []): ChatMessage
    {
        abort_unless($conversation->hasParticipant($me), 404);

        $body = trim((string) $body);
        $voice = $options['voice'] ?? null;
        if ($body === '' && ! $image && ! $voice) {
            throw new DomainException('Pesan kosong.');
        }
        if ($image && $voice) {
            throw new DomainException('Kirim gambar dan pesan suara secara terpisah.');
        }

        $other = User::find($conversation->otherId($me));
        if (! $other || ! $this->canChatWith($me, $other)) {
            throw new DomainException('Lawan bicara sudah tidak aktif. Pesan tidak terkirim.');
        }

        $attributes = ['sender_id' => $me->id, 'body' => $body === '' ? null : $body];

        if ($replyTo = $options['reply_to'] ?? null) {
            if (! $conversation->messages()->whereKey($replyTo)->exists()) {
                throw new DomainException('Pesan yang dibalas tidak ditemukan di percakapan ini.');
            }
            $attributes['reply_to_id'] = $replyTo;
        }

        if ($ref = $options['ref'] ?? null) {
            $subject = $this->referenced($ref[0], (int) $ref[1]);
            if (! $subject || ! $this->subjects->canView($me, $subject)) {
                throw new DomainException('Data yang ditautkan tidak ditemukan atau Anda tidak berhak melihatnya.');
            }
            $attributes += ['ref_type' => $ref[0], 'ref_id' => $subject->getKey()];
        }

        $disk = Storage::disk(self::IMAGE_DISK);
        $written = null;
        if ($image) {
            $compressed = $this->compressor->compress((string) $image->getRealPath());
            $written = 'chat-images/'.now()->format('Y/m').'/'.Str::random(40).'.'.$compressed['extension'];
            // File dienkripsi (APP_KEY): isi folder storage tidak bisa dibuka langsung.
            $disk->put($written, $this->cipher->encrypt($compressed['data']));
            $attributes += ['image_path' => $written, 'image_size' => $compressed['size'],
                'image_width' => $compressed['width'], 'image_height' => $compressed['height']];
        }
        if ($voice) {
            $note = $this->voice->accept($voice, (int) ($options['voice_duration'] ?? 0));
            $written = 'chat-voice/'.now()->format('Y/m').'/'.Str::random(40).'.'.$note['extension'];
            $disk->put($written, $this->cipher->encrypt($note['data']));
            $attributes += ['voice_path' => $written, 'voice_mime' => $note['mime'],
                'voice_size' => $note['size'], 'voice_duration' => $note['duration']];
        }

        try {
            return DB::transaction(function () use ($conversation, $attributes) {
                $message = $conversation->messages()->create($attributes);
                $conversation->forceFill(['last_message_at' => $message->created_at])->save();

                return $message->load('replyTo');
            });
        } catch (\Throwable $e) {
            $written && $disk->delete($written);
            throw $e;
        }
    }

    /** Objek data yang ditautkan (null bila jenis tidak dikenal / sudah dihapus). */
    public function referenced(string $type, int $id): ?Model
    {
        $def = CommentSubjects::TYPES[$type] ?? null;

        return $def ? $def['model']::query()->find($id) : null;
    }

    /**
     * Ringkasan data tertaut untuk user ini. Tanpa hak melihat → hanya jenisnya.
     *
     * @return array{type: string, id: int, accessible: bool, label: string, summary: array<string, string>, url: ?string, discuss_url: ?string}|null
     */
    public function referenceFor(?string $type, ?int $id, User $me): ?array
    {
        if (! $type || ! $id) {
            return null;
        }
        $key = $type.':'.$id.':'.$me->id;
        if (array_key_exists($key, $this->references)) {
            return $this->references[$key];
        }

        $subject = $this->referenced($type, $id);
        if (! $subject || ! $this->subjects->canView($me, $subject)) {
            return $this->references[$key] = ['type' => $type, 'id' => $id, 'accessible' => false,
                'label' => ucfirst($type).' (tidak bisa Anda buka)', 'summary' => [], 'url' => null, 'discuss_url' => null];
        }

        return $this->references[$key] = [
            'type' => $type,
            'id' => $id,
            'accessible' => true,
            'label' => ucfirst($this->subjects->label($subject)),
            'summary' => array_slice($this->subjects->summary($subject), 0, 4, true),
            'url' => $this->subjects->objectUrl($me, $subject),
            'discuss_url' => $this->subjects->threadUrl($subject),
        ];
    }

    /** Id pesan terbaru yang sudah dibaca lawan bicara (untuk tanda "dibaca"). */
    public function readUpTo(ChatConversation $conversation, User $me): int
    {
        return (int) $conversation->messages()->where('sender_id', $me->id)->whereNotNull('read_at')->max('id');
    }

    /** @return array{unread: int, latest_id: ?int, latest_from: ?string, url: string} */
    public function pollPayload(User $me): array
    {
        $base = ChatMessage::query()->where('sender_id', '!=', $me->id)->whereNull('read_at')
            ->whereIn('conversation_id', ChatConversation::forUser($me)->select('id'));
        $latest = (clone $base)->with('sender:id,name')->orderByDesc('id')->first();

        return [
            'unread' => (clone $base)->count(),
            'latest_id' => $latest?->id,
            'latest_from' => $latest?->sender?->name,
            'url' => $latest ? route('chat.show', $latest->conversation_id) : route('chat.index'),
        ];
    }

    public function unreadCount(User $me): int
    {
        return $this->pollPayload($me)['unread'];
    }

    /** Bentuk JSON satu pesan untuk chat.js (isi di-escape di browser lewat textContent). */
    public static function present(ChatMessage $m, User $me): array
    {
        $reply = $m->replyTo;

        return [
            'id' => $m->id,
            'mine' => $m->sender_id === $me->id,
            'body' => $m->body,
            'reply' => $m->reply_to_id ? [
                'id' => $m->reply_to_id,
                'mine' => $reply?->sender_id === $me->id,
                'snippet' => $reply ? Str::limit($reply->preview(), 90) : 'Pesan tidak tersedia',
                // Topik (data tertaut) pesan yang dibalas, agar balasan tetap terarah.
                'ref_label' => $reply?->ref_type ? app(self::class)->referenceFor($reply->ref_type, $reply->ref_id, $me)['label'] ?? null : null,
            ] : null,
            'ref' => app(self::class)->referenceFor($m->ref_type, $m->ref_id, $me),
            'voice' => $m->voice_path ? [
                'url' => route('chat.voice', [$m->conversation_id, $m->id]),
                'duration' => (int) $m->voice_duration,
            ] : null,
            'image' => $m->image_path ? [
                'url' => route('chat.image', [$m->conversation_id, $m->id]),
                'width' => $m->image_width,
                'height' => $m->image_height,
            ] : null,
            'time' => $m->created_at->isToday() ? $m->created_at->format('H:i') : $m->created_at->format('d/m H:i'),
            'date' => $m->created_at->translatedFormat('d M Y'),
            'iso' => $m->created_at->toIso8601String(),
        ];
    }

    /**
     * Isi gambar (terdekripsi) untuk peserta percakapan.
     *
     * @return array{data: string, mime: string}
     */
    public function image(ChatConversation $conversation, int $messageId): array
    {
        $message = $conversation->messages()->whereKey($messageId)->whereNotNull('image_path')->firstOrFail();
        $disk = Storage::disk(self::IMAGE_DISK);
        abort_unless($disk->exists($message->image_path), 404);

        return [
            'data' => $this->cipher->decrypt((string) $disk->get($message->image_path)),
            'mime' => str_ends_with($message->image_path, '.webp') ? 'image/webp' : 'image/jpeg',
        ];
    }

    /**
     * Isi pesan suara (terdekripsi) untuk peserta percakapan.
     *
     * @return array{data: string, mime: string}
     */
    public function voice(ChatConversation $conversation, int $messageId): array
    {
        $message = $conversation->messages()->whereKey($messageId)->whereNotNull('voice_path')->firstOrFail();
        $disk = Storage::disk(self::IMAGE_DISK);
        abort_unless($disk->exists($message->voice_path), 404);

        return ['data' => $this->cipher->decrypt((string) $disk->get($message->voice_path)), 'mime' => (string) $message->voice_mime];
    }

    /** Chat hanya untuk user aktif yang punya akses Billing (akun nonaktif tidak bisa membaca lagi). */
    public function canUse(User $user): bool
    {
        return $user->isActive() && $user->hasBillingAccess();
    }
}
