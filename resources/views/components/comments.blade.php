{{--
    Diskusi (komentar + @mention) untuk satu objek. Tampil hanya bila user boleh melihat objeknya.
    <x-comments :subject="$billing" />
--}}
@props(['subject', 'title' => 'Diskusi & evaluasi'])

@php
    $commentSubjects = app(\App\Services\Discussion\CommentSubjects::class);
    $me = auth()->user();
    $canComment = $me && $commentSubjects->canView($me, $subject);
    $thread = $canComment ? app(\App\Services\Discussion\CommentService::class)->thread($subject) : collect();
    $commentType = $commentSubjects->keyFor($subject);
    $returnTo = '/'.ltrim(request()->path(), '/').(request()->getQueryString() ? '?'.request()->getQueryString() : '');
@endphp

@if($canComment)
<div {{ $attributes->merge(['class' => 'card mt-4']) }} id="diskusi">
    <div class="card-header d-flex align-items-center justify-content-between py-3">
        <h2 class="h6 mb-0">
            <i class="bx bx-message-rounded-dots me-1" aria-hidden="true"></i>{{ $title }}
            <span class="badge bg-label-secondary ms-1">{{ $thread->whereNull('deleted_at')->count() }}</span>
        </h2>
        {{-- Bahas data ini lewat chat privat: data ditautkan ke pesan pertama. --}}
        @unless($me->isMitraAccount())
        <a href="{{ route('chat.index', ['ref' => $commentType.':'.$subject->getKey()]) }}" class="btn btn-sm btn-outline-primary">
            <i class="bx bx-chat me-1" aria-hidden="true"></i>Bahas via chat
        </a>
        @endunless
    </div>

    <ul class="list-group list-group-flush comment-list" aria-label="Komentar">
        @forelse($thread as $comment)
            <li class="list-group-item comment-item" id="komentar-{{ $comment->id }}">
                <div class="d-flex gap-2 align-items-start">
                    <x-profil-rekan :user="$comment->user"><x-user-avatar :user="$comment->user" /></x-profil-rekan>
                    <div class="flex-grow-1 min-w-0">
                        <div class="d-flex flex-wrap align-items-center gap-1 small">
                            <x-profil-rekan :user="$comment->user"><span class="fw-semibold text-body profil-rekan-nama">{{ $comment->user?->name ?? 'User dihapus' }}</span></x-profil-rekan>
                            <span class="text-muted">·</span>
                            <x-time :at="$comment->created_at" class="text-muted" />
                        </div>
                        @if($comment->trashed())
                            <p class="mb-0 small text-muted fst-italic">Komentar dihapus oleh penulisnya.</p>
                        @else
                            <p class="mb-0 comment-body">{!! $comment->renderedBody() !!}</p>
                        @endif
                    </div>
                    @if(! $comment->trashed() && $comment->user_id === $me->id)
                        <form method="POST" action="{{ route('comments.destroy', $comment) }}" class="flex-shrink-0" onsubmit="return confirm('Hapus komentar ini?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-icon btn-text-secondary"
                                    aria-label="Hapus komentar" title="Hapus komentar"><i class="bx bx-trash" aria-hidden="true"></i></button>
                        </form>
                    @endif
                </div>
            </li>
        @empty
            <li class="list-group-item small text-muted">{{ $me->isMitraAccount() ? 'Belum ada pertanyaan untuk invoice ini. Tim billing SKYTAMA akan menanggapi pertanyaan Anda di sini.' : 'Belum ada komentar. Tulis catatan atau evaluasi, lalu sebut rekan dengan @nama.' }}</li>
        @endforelse
    </ul>

    <div class="card-body border-top">
        <form method="POST" action="{{ route('comments.store', [$commentType, $subject->getKey()]) }}"
              data-comment-form data-mention-url="{{ route('comments.mentionable', [$commentType, $subject->getKey()]) }}">
            @csrf
            <input type="hidden" name="return_to" value="{{ $returnTo }}">
            <label for="comment-body-{{ $commentType }}-{{ $subject->getKey() }}" class="visually-hidden">Tulis komentar</label>
            <div class="position-relative">
                <textarea id="comment-body-{{ $commentType }}-{{ $subject->getKey() }}" name="body" rows="3" maxlength="{{ \App\Models\Comment::MAX_LENGTH }}"
                          class="form-control @error('body') is-invalid @enderror" required data-mention-input
                          placeholder="{{ $me->isMitraAccount() ? 'Tulis pertanyaan atau klarifikasi terkait tagihan ini…' : 'Tulis komentar… ketik @ untuk menyebut user' }}">{{ old('body') }}</textarea>
                <div class="dropdown-menu mention-menu" role="listbox" aria-label="Pilih user" data-mention-menu></div>
            </div>
            <div data-mention-ids></div>
            @error('body')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
                <small class="text-muted">{!! $me->isMitraAccount() ? 'Percakapan ini hanya dapat dilihat oleh Anda dan tim billing SKYTAMA.' : 'Ketik <strong>@</strong> lalu pilih nama. Hanya user yang berhak melihat data ini yang bisa disebut.' !!}</small>
                <button type="submit" class="btn btn-primary btn-sm"><i class="bx bx-send me-1" aria-hidden="true"></i>Kirim</button>
            </div>
        </form>
    </div>
</div>
@endif
