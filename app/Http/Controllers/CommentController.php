<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Services\Discussion\CommentService;
use App\Services\Discussion\CommentSubjects;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Diskusi (komentar + @mention) pada tagihan, pembayaran, setoran, penugasan & kunjungan.
 * Setiap aksi mengecek hak melihat objeknya; objek yang tidak boleh dilihat → 403.
 */
class CommentController extends Controller
{
    public function __construct(private CommentSubjects $subjects, private CommentService $comments) {}

    private function subject(Request $request, string $type, int $id): Model
    {
        $subject = $this->subjects->find($type, $id);
        abort_unless($this->subjects->canView($request->user(), $subject), 403, 'Anda tidak berhak melihat data ini.');

        return $subject;
    }

    public function show(Request $request, string $type, int $id): View
    {
        $subject = $this->subject($request, $type, $id);

        return view('comments.show', [
            'subject' => $subject,
            'type' => $type,
            'label' => $this->subjects->label($subject),
            'summary' => $this->subjects->summary($subject),
            'objectUrl' => $this->subjects->objectUrl($request->user(), $subject),
        ]);
    }

    public function store(Request $request, string $type, int $id): RedirectResponse|JsonResponse
    {
        $subject = $this->subject($request, $type, $id);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:'.Comment::MAX_LENGTH],
            'mentions' => ['nullable', 'array', 'max:20'],
            'mentions.*' => ['integer', 'min:1'],
            'return_to' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $comment = $this->comments->post($request->user(), $subject, $data['body'], $data['mentions'] ?? []);
        } catch (DomainException $e) {
            abort(403, $e->getMessage());
        }

        $url = $this->subjects->threadUrl($subject, $comment->id);
        // Kembali ke halaman tempat komentar ditulis (hanya path internal), atau ke halaman diskusi.
        $returnTo = $data['return_to'] ?? null;
        $target = $returnTo && str_starts_with($returnTo, '/') && ! str_starts_with($returnTo, '//')
            ? url(strtok($returnTo, '#')).'#komentar-'.$comment->id
            : $url;

        return $request->expectsJson()
            ? response()->json(['message' => 'Komentar terkirim.', 'id' => $comment->id, 'url' => $url])
            : redirect()->to($target)->with('success', 'Komentar terkirim.');
    }

    public function destroy(Request $request, Comment $comment): RedirectResponse
    {
        $subject = $comment->commentable;
        abort_unless($subject && $this->subjects->canView($request->user(), $subject), 404);

        try {
            $this->comments->delete($request->user(), $comment);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Komentar dihapus.');
    }

    /** Autocomplete @mention: hanya user yang berhak melihat objek ini. */
    public function mentionable(Request $request, string $type, int $id): JsonResponse
    {
        $subject = $this->subject($request, $type, $id);
        $q = (string) ($request->validate(['q' => ['nullable', 'string', 'max:50']])['q'] ?? '');

        return response()->json(['users' => $this->comments->mentionCandidates($subject, $request->user(), $q)]);
    }
}
