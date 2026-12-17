@extends('layouts.app')

@section('title', ($query !== '' ? 'Cari "'.$query.'"' : 'Cari').' · Panduan')

@include('guide.partials.assets')

@php($highlight = fn (string $text) => \App\Support\UserGuides::highlight($text, $terms))

@section('content')

<x-page-header title="Cari di panduan" :subtitle="$query !== '' ? count($results).' hasil untuk “'.$query.'”' : 'Ketik kata kunci untuk mencari di semua panduan Anda.'">
    <x-slot:actions>
        <a href="{{ route('guide.index') }}" class="btn btn-outline-secondary">
            <i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Semua panduan
        </a>
    </x-slot:actions>
</x-page-header>

<x-guide.search :query="$query" />

@if($query !== '' && $terms === [])
    <div class="alert alert-warning">Kata kunci terlalu pendek. Ketik minimal 2 huruf.</div>
@elseif($query !== '' && $results === [])
    <div class="card guide-empty">
        <div class="card-body text-center py-5">
            <i class="bx bx-search-alt display-6 text-muted" aria-hidden="true"></i>
            <h2 class="h5 mt-3">Tidak ada hasil untuk “{{ $query }}”</h2>
            <p class="text-muted mb-0">Coba kata lain yang lebih pendek atau periksa ejaannya. Pencarian hanya mencari di panduan yang boleh Anda baca.</p>
        </div>
    </div>
@elseif($results)
    <ol class="list-unstyled guide-search-list" aria-label="Hasil pencarian">
        @foreach($results as $result)
            @php($g = $guides[$result['guide']])
            <li>
                <a class="card guide-search-item text-body text-decoration-none"
                   href="{{ route('guide.show', ['guide' => $result['guide'], 'sorot' => $query]).($result['id'] !== '' ? '#'.$result['id'] : '') }}">
                    <span class="card-body d-block">
                        <span class="guide-result-path"><i class="bx {{ $g['icon'] }}" aria-hidden="true"></i> {{ $g['title'] }}</span>
                        <span class="guide-result-title">{!! $highlight($result['heading']) !!}</span>
                        @if($result['snippet'] !== '')
                            <span class="guide-result-snippet">{!! $highlight($result['snippet']) !!}</span>
                        @endif
                    </span>
                </a>
            </li>
        @endforeach
    </ol>
@endif

@endsection
