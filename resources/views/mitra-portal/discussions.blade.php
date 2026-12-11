@extends('layouts.app')

@section('title', 'Pertanyaan Tagihan')

@section('content')

<x-page-header title="Pertanyaan tagihan" subtitle="Ajukan klarifikasi tagihan pada invoice terkait. Tim billing SKYTAMA akan menanggapi melalui halaman ini." />

<div class="row g-4">
    <div class="col-lg-7">
        <x-card title="Pesan terbaru">
            @forelse($comments as $comment)
                <a href="{{ route('mitra-portal.billings.show', $comment->commentable_id) }}#komentar-{{ $comment->id }}" class="d-flex gap-2 text-body {{ $loop->last ? '' : 'mb-3 pb-3 border-bottom' }}">
                    <x-user-avatar :user="$comment->user" />
                    <span class="min-w-0">
                        <small class="text-muted d-block">{{ $comment->user?->name ?? '-' }} · {{ $comment->commentable?->invoice_number }} · {{ $comment->created_at->diffForHumans() }}</small>
                        <span>{{ \Illuminate\Support\Str::limit($comment->trashed() ? 'Pesan dihapus' : $comment->body, 200) }}</span>
                    </span>
                </a>
            @empty
                <x-empty text="Belum ada pertanyaan tagihan." />
            @endforelse
        </x-card>
    </div>
    <div class="col-lg-5">
        <x-card title="Ajukan pertanyaan" subtitle="Pilih invoice yang ingin diklarifikasi.">
            <div class="list-group list-group-flush">
                @forelse($invoices as $invoice)
                    <a href="{{ route('mitra-portal.billings.show', $invoice) }}#diskusi" class="list-group-item list-group-item-action d-flex justify-content-between">
                        <span>{{ $invoice->invoice_number }}<small class="d-block text-muted">{{ $invoice->period_start?->translatedFormat('F Y') }}</small></span>
                        <span class="text-end">@rupiah($invoice->total_amount)<small class="d-block text-muted">{{ $invoice->status === 'paid' ? 'Lunas' : 'Belum lunas' }}</small></span>
                    </a>
                @empty
                    <x-empty text="Belum ada invoice." />
                @endforelse
            </div>
        </x-card>
    </div>
</div>

@endsection
