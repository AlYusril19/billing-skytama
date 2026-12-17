@extends('layouts.app')

@section('title', $guide['title'].' · Panduan')

@include('guide.partials.assets')

@section('content')

<x-page-header :title="$guide['title']" :subtitle="$guide['audience']">
    <x-slot:actions>
        <a href="{{ route('guide.index') }}" class="btn btn-outline-secondary">
            <i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Semua panduan
        </a>
        @if(count($toc) > 1)
            <button type="button" class="btn btn-outline-secondary" data-guide-fold-all hidden>
                <i class="bx bx-collapse-vertical me-1" aria-hidden="true"></i><span>Lipat semua</span>
            </button>
        @endif
        <button type="button" class="btn btn-outline-primary" onclick="window.print()">
            <i class="bx bx-printer me-1" aria-hidden="true"></i>Cetak
        </button>
    </x-slot:actions>
</x-page-header>

<x-guide.search />

<div class="row g-4">
    <div class="col-lg-3 guide-nav d-print-none">
        <div class="guide-aside">
            @if($toc)
                <details class="card guide-panel mb-3" data-guide-panel>
                    <summary class="card-header guide-panel-title">
                        <span><i class="bx bx-list-ul me-1" aria-hidden="true"></i>Di halaman ini</span>
                        <i class="bx bx-chevron-down guide-panel-caret" aria-hidden="true"></i>
                    </summary>
                    <nav class="guide-toc" aria-label="Daftar isi halaman ini">
                        <ol class="list-unstyled mb-0">
                            @foreach($toc as $item)
                                <li class="guide-toc-{{ $item['level'] }}"><a href="#{{ $item['id'] }}" data-toc-link="{{ $item['id'] }}">{{ $item['text'] }}</a></li>
                            @endforeach
                        </ol>
                    </nav>
                </details>
            @endif
            <details class="card guide-panel" data-guide-panel>
                <summary class="card-header guide-panel-title">
                    <span><i class="bx bx-book-open me-1" aria-hidden="true"></i>Panduan lain</span>
                    <i class="bx bx-chevron-down guide-panel-caret" aria-hidden="true"></i>
                </summary>
                <nav aria-label="Daftar panduan">
                    <div class="list-group list-group-flush">
                        @foreach($guides as $k => $g)
                            <a href="{{ route('guide.show', $k) }}" class="list-group-item list-group-item-action d-flex align-items-center gap-2 {{ $k === $key ? 'active' : '' }}"
                               @if($k === $key) aria-current="page" @endif>
                                <i class="bx {{ $g['icon'] }}" aria-hidden="true"></i>{{ $g['title'] }}
                            </a>
                        @endforeach
                    </div>
                </nav>
            </details>
        </div>
    </div>
    <div class="col-lg-9">
        <article class="card guide-article" data-guide-article>
            <div class="guide-progress d-print-none" aria-hidden="true"><span data-guide-progress></span></div>
            <div class="card-body">
                <p class="guide-meta small text-muted d-print-none">
                    <i class="bx bx-time-five" aria-hidden="true"></i> ± {{ $minutes }} menit baca
                    @if(count($toc) > 1)
                        <span class="mx-1">·</span>{{ count($toc) }} bagian
                    @endif
                </p>
                <div class="guide-body">
                    {!! $html !!}
                </div>
            </div>
        </article>
        <div class="d-flex flex-wrap justify-content-between gap-2 mt-3 guide-nav d-print-none">
            @if($previous)
                <a href="{{ route('guide.show', $previous) }}" class="btn btn-outline-secondary" rel="prev">← {{ $guides[$previous]['title'] }}</a>
            @else <span></span> @endif
            @if($next)
                <a href="{{ route('guide.show', $next) }}" class="btn btn-outline-primary" rel="next">{{ $guides[$next]['title'] }} →</a>
            @endif
        </div>
    </div>
</div>

<button type="button" class="btn btn-primary btn-icon rounded-circle guide-top d-print-none" data-guide-top aria-label="Kembali ke atas" hidden>
    <i class="bx bx-up-arrow-alt" aria-hidden="true"></i>
</button>

@endsection
