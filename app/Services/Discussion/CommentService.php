<?php

namespace App\Services\Discussion;

use App\Events\NotificationCenter\ActivityOccurred;
use App\Models\Comment;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Audit\AuditLogger;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Komentar kontekstual + @mention. Pemanggil (controller) sudah memastikan user boleh melihat
 * objek; service ini mengecek ulang dan memvalidasi setiap user yang di-mention.
 */
class CommentService
{
    public function __construct(private CommentSubjects $subjects, private AuditLogger $audit) {}

    /** @return Collection<int, Comment> */
    public function thread(Model $subject): Collection
    {
        return Comment::withTrashed()
            ->where('commentable_type', $subject->getMorphClass())->where('commentable_id', $subject->getKey())
            ->with(['user:id,name,photo,email,nohp,role,status', 'user.roles:id,name', 'mentions:id,name'])
            ->orderBy('created_at')->orderBy('id')->get();
    }

    public function count(Model $subject): int
    {
        return Comment::where('commentable_type', $subject->getMorphClass())->where('commentable_id', $subject->getKey())->count();
    }

    /**
     * @param  list<int>  $mentionIds  user yang dipilih dari autocomplete
     *
     * @throws ValidationException mention ke user yang tidak berhak melihat objek
     */
    public function post(User $author, Model $subject, string $body, array $mentionIds = []): Comment
    {
        if (! $this->subjects->canView($author, $subject)) {
            throw new DomainException('Anda tidak berhak mengomentari data ini.');
        }

        $body = trim($body);
        $mentioned = $this->resolveMentions($subject, $body, $mentionIds, $author);

        return DB::transaction(function () use ($author, $subject, $body, $mentioned) {
            $comment = Comment::create([
                'commentable_type' => $subject->getMorphClass(),
                'commentable_id' => $subject->getKey(),
                'user_id' => $author->id,
                'body' => $body,
            ]);
            $comment->mentions()->attach($mentioned->pluck('id')->mapWithKeys(fn ($id) => [$id => ['created_at' => now()]])->all());

            $label = $this->subjects->label($subject);
            $this->audit->record('comment.created', $this->subjects->module($subject), $subject, null,
                ['comment_id' => $comment->id, 'mentions' => $mentioned->pluck('name')->all()],
                'Komentar pada '.$label);

            $this->notify($comment, $subject, $author, $mentioned);

            return $comment->load('user:id,name,photo', 'mentions:id,name');
        });
    }

    /** Hanya penulis yang bisa menghapus komentarnya (soft delete; jejak audit tetap). */
    public function delete(User $user, Comment $comment): void
    {
        if ($comment->user_id !== $user->id) {
            throw new DomainException('Hanya penulis yang bisa menghapus komentar ini.');
        }

        $comment->delete();
        if ($subject = $comment->commentable) {
            $this->audit->record('comment.deleted', $this->subjects->module($subject), $subject, null,
                ['comment_id' => $comment->id], 'Hapus komentar pada '.$this->subjects->label($subject));
        }
    }

    /**
     * User yang boleh di-mention (punya akses ke objek), untuk autocomplete.
     *
     * @return Collection<int, array{id: int, name: string}>
     */
    public function mentionCandidates(Model $subject, User $author, string $q = '', int $limit = 8): Collection
    {
        // Akun mitra tidak menelusuri daftar staf; pengelola mitra otomatis diberi tahu.
        if ($author->isMitraAccount()) {
            return collect();
        }
        $q = trim($q);

        return User::query()->whereIn('id', $this->subjects->viewerIds($subject)->all())
            ->whereKeyNot($author->id)
            ->when($q !== '', fn ($w) => $w->where('name', 'like', '%'.$q.'%'))
            ->orderBy('name')->limit($limit)->get(['id', 'name'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name]);
    }

    /**
     * Mention = user dipilih (mentionIds) yang namanya masih tertulis "@Nama" di isi komentar.
     * Tanpa JavaScript, "@Nama Lengkap" yang cocok dengan user berhak juga dikenali.
     *
     * @return Collection<int, User>
     */
    private function resolveMentions(Model $subject, string $body, array $mentionIds, User $author): Collection
    {
        if ($author->isMitraAccount()) {
            return collect();
        }
        $viewers = $this->subjects->viewerIds($subject);
        $requested = User::query()->whereIn('id', array_map('intval', $mentionIds))->get(['id', 'name', 'status']);

        $denied = $requested->filter(fn (User $u) => ! $viewers->contains($u->id));
        if ($denied->isNotEmpty()) {
            throw ValidationException::withMessages(['body' => $denied->pluck('name')->implode(', ')
                .' tidak berhak melihat '.$this->subjects->label($subject).', sehingga tidak bisa di-mention.']);
        }

        $typed = User::query()->whereIn('id', $viewers->all())->get(['id', 'name'])
            ->filter(fn (User $u) => Str::contains($body, '@'.$u->name));

        return $requested->merge($typed)->unique('id')
            ->filter(fn (User $u) => $u->id !== $author->id && Str::contains($body, '@'.$u->name))
            ->values();
    }

    /** Mention → kategori `mention`; peserta diskusi & pemilik objek → kategori `comment`. */
    private function notify(Comment $comment, Model $subject, User $author, Collection $mentioned): void
    {
        $label = $this->subjects->label($subject);
        $base = [
            'module' => $this->subjects->module($subject),
            'body' => Str::limit($comment->body, 200),
            'reference' => $this->subjects->reference($subject),
            'url' => $this->subjects->threadUrl($subject, $comment->id),
            'subject_type' => $comment->getMorphClass(),
            'subject_id' => $comment->id,
            'actor_id' => $author->id,
            'actor_name' => $author->name,
            'dedupe_key' => 'comment:'.$comment->id,
        ];

        if ($mentioned->isNotEmpty()) {
            ActivityOccurred::dispatch($mentioned->pluck('id')->all(), $base + [
                'category' => UserNotification::CATEGORY_MENTION,
                'type' => 'comment.mention',
                'title' => $author->name.' menyebut Anda di '.$label,
            ]);
        }

        $participants = Comment::where('commentable_type', $subject->getMorphClass())->where('commentable_id', $subject->getKey())
            ->pluck('user_id')->merge($this->subjects->ownerIds($subject))->merge($this->subjects->watcherIds($subject))->unique()
            ->reject(fn ($id) => $id === $author->id || $mentioned->contains('id', $id));
        // Hanya yang masih berhak melihat objeknya.
        $participants = $participants->intersect($this->subjects->viewerIds($subject))->values();

        if ($participants->isNotEmpty()) {
            ActivityOccurred::dispatch($participants->all(), $base + [
                'category' => UserNotification::CATEGORY_COMMENT,
                'type' => 'comment.created',
                'title' => $author->name.' mengomentari '.$label,
            ]);
        }
    }
}
