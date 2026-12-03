<?php

namespace App\Http\Controllers;

use App\Models\ChatMessage;
use App\Models\User;
use App\Services\Chat\ChatService;
use App\Services\Chat\ChatVoiceNote;
use App\Services\Discussion\CommentSubjects;
use App\Support\Presence;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Pesan privat 1-on-1. Tanpa permission khusus: semua user Billing boleh chat, tetapi hanya
 * peserta percakapan yang bisa membuka / mengirim (id percakapan lain → 404).
 */
class ChatController extends Controller
{
    public function __construct(private ChatService $chat) {}

    public function index(Request $request): View
    {
        return view('chat.index', [
            'threads' => $this->chat->inbox($request->user()),
            'conversation' => null,
            'other' => null,
            'messages' => collect(),
            'readUpTo' => 0,
            'ref' => $this->refContext($request),
        ]);
    }

    public function show(Request $request, int $conversation): View
    {
        $me = $request->user();
        $conv = $this->chat->find($me, $conversation);
        $messages = $this->chat->messages($conv, $me);

        return view('chat.index', [
            'threads' => $this->chat->inbox($me),
            'conversation' => $conv,
            'other' => $conv->other($me),
            'messages' => $messages,
            'readUpTo' => $this->chat->readUpTo($conv, $me),
            'ref' => $this->refContext($request),
        ]);
    }

    /**
     * Data yang hendak dibahas (?ref=tagihan:12), dibawa dari tombol "Bahas via chat".
     * Hanya bila user ini berhak melihatnya; selain itu diabaikan diam-diam.
     */
    private function refContext(Request $request): ?array
    {
        $raw = (string) $request->query('ref', '');
        if (! preg_match('/^([a-z]{3,20}):(\d{1,12})$/', $raw, $m) || ! isset(CommentSubjects::TYPES[$m[1]])) {
            return null;
        }
        $ref = $this->chat->referenceFor($m[1], (int) $m[2], $request->user());

        return $ref && $ref['accessible'] ? $ref + ['param' => $raw] : null;
    }

    /** Cari user untuk memulai percakapan. */
    public function users(Request $request): JsonResponse
    {
        $q = $request->validate(['q' => ['nullable', 'string', 'max:50']])['q'] ?? '';

        return response()->json(['users' => $this->chat->searchUsers($request->user(), (string) $q)->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'role' => implode(', ', $u->billingRoleNames()),
            'url' => route('chat.start', $u->id),
        ])]);
    }

    public function start(Request $request, int $user): RedirectResponse
    {
        $other = User::findOrFail($user);

        try {
            $conv = $this->chat->conversationWith($request->user(), $other);
        } catch (DomainException $e) {
            return redirect()->route('chat.index')->with('error', $e->getMessage());
        }

        $ref = $this->refContext($request);

        return redirect()->route('chat.show', array_filter([$conv->id, 'ref' => $ref['param'] ?? null]));
    }

    /** Polling: pesan baru setelah ?after=id + id terakhir yang sudah dibaca lawan bicara. */
    public function poll(Request $request, int $conversation): JsonResponse
    {
        $me = $request->user();
        $conv = $this->chat->find($me, $conversation);
        $after = (int) ($request->validate(['after' => ['nullable', 'integer', 'min:0']])['after'] ?? 0);

        return response()->json([
            'messages' => $this->chat->messages($conv, $me, $after)->map(fn (ChatMessage $m) => ChatService::present($m, $me))->values(),
            'read_up_to' => $this->chat->readUpTo($conv, $me),
            'presence' => Presence::payload($conv->other($me)),
        ]);
    }

    public function send(Request $request, int $conversation): JsonResponse|RedirectResponse
    {
        $me = $request->user();
        $conv = $this->chat->find($me, $conversation);
        $data = $request->validate([
            'body' => ['nullable', 'required_without_all:image,voice', 'string', 'max:'.ChatMessage::MAX_LENGTH],
            // Tanpa ukuran minimal; file besar dikompres server jadi <= 250 KB (browser juga mengompres dulu).
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif,bmp', 'max:'.ChatMessage::MAX_UPLOAD_KB],
            // Pesan suara sudah dikompres saat direkam (Opus/AAC bitrate rendah); diperiksa di ChatVoiceNote.
            'voice' => ['nullable', 'file', 'max:'.intdiv(ChatVoiceNote::MAX_BYTES, 1024)],
            'voice_duration' => ['nullable', 'required_with:voice', 'integer', 'min:1', 'max:'.ChatVoiceNote::MAX_SECONDS],
            'reply_to' => ['nullable', 'integer', 'min:1'],
            'ref_type' => ['nullable', 'required_with:ref_id', 'string', 'in:'.implode(',', array_keys(CommentSubjects::TYPES))],
            'ref_id' => ['nullable', 'required_with:ref_type', 'integer', 'min:1'],
        ], [
            'body.required_without_all' => 'Tulis pesan, pilih gambar, atau rekam pesan suara.',
            'image.mimes' => 'Gambar harus JPG, PNG, WebP, GIF, atau BMP.',
            'image.max' => 'Gambar terlalu besar (maks. 20 MB sebelum dikompres).',
            'voice.max' => 'Pesan suara terlalu besar.',
            'voice_duration.max' => 'Pesan suara maksimal 5 menit.',
        ]);

        try {
            $message = $this->chat->send($conv, $me, $data['body'] ?? null, $request->file('image'), [
                'voice' => $request->file('voice'),
                'voice_duration' => $data['voice_duration'] ?? null,
                'reply_to' => $data['reply_to'] ?? null,
                'ref' => isset($data['ref_type'], $data['ref_id']) ? [$data['ref_type'], (int) $data['ref_id']] : null,
            ]);
        } catch (DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }

        return $request->expectsJson()
            ? response()->json(['message' => ChatService::present($message, $me)])
            : redirect()->route('chat.show', $conv->id);
    }

    /** Gambar chat (terenkripsi di disk): hanya dua peserta (selain itu 404). */
    public function image(Request $request, int $conversation, int $message): Response
    {
        $image = $this->chat->image($this->chat->find($request->user(), $conversation), $message);

        return response($image['data'], 200, [
            'Content-Type' => $image['mime'],
            'Content-Length' => (string) strlen($image['data']),
            'Content-Disposition' => 'inline',
        ]);
    }

    /** Pesan suara (terenkripsi di disk): hanya dua peserta (selain itu 404). */
    public function voice(Request $request, int $conversation, int $message): Response
    {
        $voice = $this->chat->voice($this->chat->find($request->user(), $conversation), $message);

        return response($voice['data'], 200, [
            'Content-Type' => $voice['mime'],
            'Content-Length' => (string) strlen($voice['data']),
            'Content-Disposition' => 'inline',
            'Accept-Ranges' => 'none',
        ]);
    }
}
