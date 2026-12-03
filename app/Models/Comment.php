<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Komentar kontekstual pada objek (tagihan, pembayaran, setoran, penugasan, kunjungan).
 * Akses baca/tulis mengikuti hak melihat objeknya (App\Services\Discussion\CommentSubjects).
 */
class Comment extends Model
{
    use SoftDeletes;

    public const MAX_LENGTH = 2000;

    protected $fillable = ['commentable_type', 'commentable_id', 'user_id', 'body'];

    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function mentions(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'comment_mentions')->withPivot('created_at');
    }

    /**
     * Isi aman untuk HTML: di-escape, baris baru dipertahankan, @Nama user yang di-mention disorot.
     */
    public function renderedBody(): string
    {
        $html = e($this->body);

        foreach ($this->mentions->sortByDesc(fn (User $u) => mb_strlen($u->name)) as $user) {
            $name = e('@'.$user->name);
            $html = str_replace($name, '<span class="comment-mention">'.$name.'</span>', $html);
        }

        return nl2br($html, false);
    }
}
