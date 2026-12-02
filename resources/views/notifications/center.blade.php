@extends('layouts.app')

@section('title', 'Pusat Notifikasi')

@section('content')
@php($tab = $filters['tab'])

<x-page-header title="Pusat Notifikasi"
               subtitle="Notifikasi untuk Anda dari modul Billing. Persetujuan tetap diproses di halaman modul asalnya; membaca atau mengarsipkan notifikasi tidak mengubah status approval.">
    <x-slot:actions>
        @if($tab !== 'archived' && $counts[$tab] > 0)
            <form method="POST" action="{{ route('inbox.read-all') }}">
                @csrf
                <input type="hidden" name="tab" value="{{ $tab }}">
                <button type="submit" class="btn btn-outline-primary btn-sm">
                    <i class="bx bx-check-double me-1" aria-hidden="true"></i>Tandai semua dibaca
                </button>
            </form>
        @endif
    </x-slot:actions>
</x-page-header>

<div class="row g-3 mb-4">
    <div class="col-12 col-sm-4">
        <x-stat label="Belum dibaca" :value="$summary['unread']" icon="bx-bell" color="primary"
                :href="route('inbox.index', ['read' => 'unread'])" />
    </div>
    <div class="col-12 col-sm-4">
        <x-stat label="Approval menunggu tindakan Anda" :value="$summary['approvals']" icon="bx-check-shield" color="warning"
                hint="Dihitung dari modul asal" />
    </div>
    <div class="col-12 col-sm-4">
        <x-stat label="Mention belum dibaca" :value="$summary['mentions']" icon="bx-at" color="info"
                :href="route('inbox.index', ['tab' => 'mention'])" />
    </div>
</div>

@if($summary['approval_items'])
    <div class="card mb-4">
        <div class="card-body py-3">
            <h2 class="h6 mb-2">Approval yang menunggu</h2>
            <div class="d-flex flex-wrap gap-2">
                @foreach($summary['approval_items'] as $item)
                    <a href="{{ $item['url'] }}" class="btn btn-sm btn-outline-warning">
                        <span class="badge bg-warning me-1">{{ $item['count'] }}</span>{{ ucfirst($item['label']) }}
                    </a>
                @endforeach
            </div>
        </div>
    </div>
@endif

<ul class="nav nav-tabs flex-nowrap overflow-auto mb-3 inbox-tabs" role="tablist" aria-label="Kategori notifikasi">
    @foreach($tabs as $key => [$label])
        <li class="nav-item" role="presentation">
            <a href="{{ route('inbox.index', $key === 'all' ? [] : ['tab' => $key]) }}"
               class="nav-link text-nowrap {{ $tab === $key ? 'active' : '' }}" @if($tab === $key) aria-current="page" @endif>
                {{ $label }}
                @if($counts[$key] > 0)
                    <span class="badge rounded-pill {{ $key === 'archived' ? 'bg-label-secondary' : 'bg-danger' }} ms-1"
                          title="{{ $key === 'archived' ? 'Jumlah arsip' : 'Belum dibaca' }}">{{ $counts[$key] > 99 ? '99+' : $counts[$key] }}</span>
                @endif
            </a>
        </li>
    @endforeach
</ul>

<x-filter :action="route('inbox.index')">
    <input type="hidden" name="tab" value="{{ $tab === 'all' ? '' : $tab }}">
    <div class="col-12 col-md-4">
        <label class="form-label" for="f-q">Cari</label>
        <input id="f-q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control"
               placeholder="Judul, isi, no. invoice / kwitansi / referensi" maxlength="100">
    </div>
    <div class="col-6 col-md-2">
        <label class="form-label" for="f-from">Dari</label>
        <input id="f-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-control">
    </div>
    <div class="col-6 col-md-2">
        <label class="form-label" for="f-to">Sampai</label>
        <input id="f-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-control">
    </div>
    <div class="col-6 col-md-2">
        <label class="form-label" for="f-read">Status baca</label>
        <select id="f-read" name="read" class="form-select">
            <option value="">Semua</option>
            <option value="unread" @selected(($filters['read'] ?? '') === 'unread')>Belum dibaca</option>
            <option value="read" @selected(($filters['read'] ?? '') === 'read')>Sudah dibaca</option>
        </select>
    </div>
    <div class="col-6 col-md-2">
        <label class="form-label" for="f-module">Modul</label>
        <select id="f-module" name="module" class="form-select">
            <option value="">Semua</option>
            @foreach(\App\Models\UserNotification::MODULES as $key => $label)
                <option value="{{ $key }}" @selected(($filters['module'] ?? '') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-6 col-md-3">
        <label class="form-label" for="f-actor">Pengirim</label>
        <select id="f-actor" name="actor" class="form-select">
            <option value="">Semua</option>
            @foreach($senders as $id => $name)
                <option value="{{ $id }}" @selected((string) ($filters['actor'] ?? '') === (string) $id)>{{ $name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-6 col-md-2">
        <label class="form-label" for="f-approval">Status approval</label>
        <select id="f-approval" name="approval" class="form-select">
            <option value="">Semua</option>
            @foreach(\App\Models\UserNotification::APPROVAL_STATUSES as $key => [$label])
                <option value="{{ $key }}" @selected(($filters['approval'] ?? '') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-6 col-md-2">
        <label class="form-label" for="f-priority">Prioritas</label>
        <select id="f-priority" name="priority" class="form-select">
            <option value="">Semua</option>
            @foreach(\App\Models\UserNotification::PRIORITIES as $key => $label)
                <option value="{{ $key }}" @selected(($filters['priority'] ?? '') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
</x-filter>

<div class="card">
    @if($notifications->isEmpty())
        <x-empty :text="$tab === 'archived' ? 'Belum ada notifikasi yang diarsipkan.' : 'Tidak ada notifikasi.'" />
    @else
        <ul class="list-group list-group-flush inbox-list" aria-label="Daftar notifikasi">
            @foreach($notifications as $n)
                @include('notifications._item', ['n' => $n, 'compact' => false])
            @endforeach
        </ul>
    @endif
</div>

<div class="mt-3">
    {{ $notifications->links() }}
</div>
@endsection
