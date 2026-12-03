{{-- Tombol kecil ke halaman diskusi objek (untuk baris tabel). <x-comment-link :subject="$payment" /> --}}
@props(['subject', 'label' => 'Diskusi'])
@php($commentType = app(\App\Services\Discussion\CommentSubjects::class)->keyFor($subject))
<a href="{{ route('comments.show', [$commentType, $subject->getKey()]) }}"
   {{ $attributes->merge(['class' => 'btn btn-sm btn-icon btn-outline-secondary']) }}
   title="{{ $label }}" aria-label="{{ $label }} {{ $commentType }} #{{ $subject->getKey() }}">
    <i class="bx bx-message-rounded-dots" aria-hidden="true"></i>
</a>
