@extends('layouts.app')

@section('title', $guide['title'].' · Panduan')

@push('styles')
<style>
    .guide-body { max-width: 52rem; line-height: 1.7; font-size: .975rem; }
    .guide-body h1 { font-size: 1.5rem; margin-bottom: 1rem; }
    .guide-body h2 { font-size: 1.15rem; margin-top: 2rem; padding-top: .5rem; border-top: 1px solid #eceef1; }
    .guide-body h3 { font-size: 1rem; margin-top: 1.5rem; }
    .guide-body table { width: 100%; margin: 1rem 0; border-collapse: collapse; font-size: .9rem; }
    .guide-body th, .guide-body td { border: 1px solid #e4e6e8; padding: .45rem .6rem; vertical-align: top; }
    .guide-body th { background: #f5f5f9; }
    .guide-body blockquote { border-left: 4px solid #696cff; background: #f5f5ff; padding: .6rem 1rem; margin: 1rem 0; border-radius: .25rem; }
    .guide-body blockquote p:last-child { margin-bottom: 0; }
    .guide-body code { background: #f5f5f9; padding: .1rem .35rem; border-radius: .25rem; }
    .guide-body li { margin-bottom: .25rem; }
    @media print { .guide-nav { display: none !important; } }
</style>
@endpush

@section('content')

<x-page-header :title="$guide['title']" :subtitle="$guide['audience']">
    <x-slot:actions>
        <a href="{{ route('guide.index') }}" class="btn btn-outline-secondary">
            <i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Semua panduan
        </a>
        <button type="button" class="btn btn-outline-primary" onclick="window.print()">
            <i class="bx bx-printer me-1" aria-hidden="true"></i>Cetak
        </button>
    </x-slot:actions>
</x-page-header>

<div class="row g-4">
    <div class="col-lg-3 guide-nav">
        <nav class="card" aria-label="Daftar panduan">
            <div class="list-group list-group-flush">
                @foreach($guides as $k => $g)
                    <a href="{{ route('guide.show', $k) }}" class="list-group-item list-group-item-action d-flex align-items-center gap-2 {{ $k === $key ? 'active' : '' }}"
                       @if($k === $key) aria-current="page" @endif>
                        <i class="bx {{ $g['icon'] }}" aria-hidden="true"></i>{{ $g['title'] }}
                    </a>
                @endforeach
            </div>
        </nav>
    </div>
    <div class="col-lg-9">
        <article class="card">
            <div class="card-body guide-body">
                {!! $html !!}
            </div>
        </article>
        <div class="d-flex justify-content-between mt-3 guide-nav">
            @if($previous)
                <a href="{{ route('guide.show', $previous) }}" class="btn btn-outline-secondary">← {{ $guides[$previous]['title'] }}</a>
            @else <span></span> @endif
            @if($next)
                <a href="{{ route('guide.show', $next) }}" class="btn btn-outline-primary">{{ $guides[$next]['title'] }} →</a>
            @endif
        </div>
    </div>
</div>

@endsection
