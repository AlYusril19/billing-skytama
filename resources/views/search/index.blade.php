@extends('layouts.app')

@section('title', $query !== '' ? 'Cari "'.$query.'"' : 'Cari')

@php($highlight = fn (string $text) => \App\Support\UserGuides::highlight($text, \App\Support\UserGuides::terms($query)))

@section('content')

<x-page-header title="Hasil pencarian" :subtitle="$query !== '' ? 'Untuk “'.$query.'”' : 'Ketik kata kunci di kotak cari di atas.'" />

@if($query !== '' && mb_strlen($query) < \App\Services\Search\GlobalSearchService::MIN_LENGTH)
    <div class="alert alert-warning">Kata kunci terlalu pendek. Ketik minimal 2 huruf.</div>
@elseif($query !== '')
    {{-- Menu yang cocok diisi search.js dari menu samping. --}}
    <div class="search-page" data-search-page="{{ $query }}">
        @foreach($groups as $group)
            <section class="card search-card" aria-labelledby="cari-{{ $group['key'] }}">
                <h2 class="search-group" id="cari-{{ $group['key'] }}">{{ $group['label'] }}@if($group['total'] > 1) <span>{{ $group['total'] }}</span>@endif</h2>
                @foreach($group['items'] as $item)
                    <a class="search-item" href="{{ $item['url'] }}">
                        <i class="bx {{ $group['icon'] }}" aria-hidden="true"></i>
                        <span><b>{!! $highlight($item['title']) !!}</b>@if($item['subtitle'] !== '')<small>{!! $highlight($item['subtitle']) !!}</small>@endif</span>
                    </a>
                @endforeach
                @if($group['more'])
                    <a class="search-more" href="{{ $group['more'] }}">Lihat semua {{ $group['total'] }} hasil</a>
                @endif
            </section>
        @endforeach
    </div>
    <div class="card" data-search-empty @if($groups) hidden @endif>
        <div class="card-body text-center py-5">
            <i class="bx bx-search-alt display-6 text-muted" aria-hidden="true"></i>
            <h2 class="h5 mt-3">Tidak ada hasil untuk “{{ $query }}”</h2>
            <p class="text-muted mb-0">Coba kata yang lebih pendek atau periksa ejaannya. Hanya data yang boleh Anda buka yang dicari.</p>
        </div>
    </div>
@endif

@endsection
