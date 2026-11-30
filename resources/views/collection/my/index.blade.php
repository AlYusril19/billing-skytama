@extends('layouts.app')

@section('title', 'Tugas Penagihan Saya')

@section('content')

<x-page-header title="Tugas Penagihan Saya" subtitle="Hanya pelanggan yang ditugaskan kepada Anda.">
    <x-slot:actions>
        <a href="{{ route('collection.app') }}" class="btn btn-primary"><i class="bx bx-mobile-alt me-1" aria-hidden="true"></i>App Offline</a>
        <a href="{{ route('collection.my.history') }}" class="btn btn-outline-secondary"><i class="bx bx-history me-1" aria-hidden="true"></i>Riwayat</a>
    </x-slot:actions>
</x-page-header>

@if(! $period)
    <div class="card"><x-empty text="Belum ada pelanggan yang ditugaskan kepada Anda." /></div>
@else
    <form method="GET" class="mb-3" data-live-filter>
        <label for="periode" class="form-label small text-muted mb-1">Periode ringkasan</label>
        <select id="periode" name="periode" class="form-select js-select2">
            @foreach($periods as $p)<option value="{{ $p->id }}" @selected($p->id === $period->id)>{{ $p->code }}</option>@endforeach
        </select>
    </form>

    <div class="card mb-3">
        <div class="card-body">
            @include('collection.partials.target-bar', ['totals' => $summary])
        </div>
    </div>

    <div class="row g-2 mb-3">
        <div class="col-6 col-lg-3"><x-stat label="Pelanggan" :value="$summary['customers']" icon="bx-user" /></div>
        <div class="col-6 col-lg-3"><x-stat label="Tagihan ditugaskan" :value="$summary['responsibility']" money icon="bx-receipt" color="info" /></div>
        <div class="col-6 col-lg-3"><x-stat label="Outstanding" :value="$summary['outstanding']" money icon="bx-wallet" color="warning" /></div>
        <div class="col-6 col-lg-3"><x-stat label="Terkumpul (disahkan)" :value="$summary['collected']" money icon="bx-check-circle" color="success" :hint="$summary['pending'] > 0 ? 'Menunggu pengesahan Rp'.number_format($summary['pending'], 0, ',', '.') : null" /></div>
        <div class="col-4"><x-stat label="Lunas" :value="$summary['paid_customers']" color="success" /></div>
        <div class="col-4"><x-stat label="Sebagian" :value="$summary['partial_customers']" color="warning" /></div>
        <div class="col-4"><x-stat label="Belum bayar" :value="$summary['unpaid_customers']" color="danger" /></div>
    </div>
@endif

<h2 class="h5 mt-4 mb-2">Harus ditagih ({{ $tasks->count() }})</h2>

<form method="GET" class="row g-2 mb-3" role="search" data-live-filter>
    @if($period)<input type="hidden" name="periode" value="{{ $period->id }}">@endif
    <div class="col-12 col-md-7">
        <input type="search" name="q" value="{{ $q }}" class="form-control" placeholder="Cari nama / kode pelanggan" aria-label="Cari pelanggan">
    </div>
    <div class="col-12 col-md-5">
        <select name="desa" class="form-select js-select2" aria-label="Filter desa">
            <option value="">Semua desa</option>
            @foreach($villages as $v)<option value="{{ $v->village_key }}" @selected($village === $v->village_key)>{{ $v->village_name }} ({{ $v->n }})</option>@endforeach
        </select>
    </div>
    <button type="submit" class="visually-hidden">Cari</button>
</form>

@forelse($tasks->groupBy(fn ($r) => $r['a']->village_name ?: 'Tanpa desa') as $villageName => $group)
    <h3 class="h6 text-muted text-uppercase mt-3 mb-2">{{ $villageName }} <span class="badge bg-label-secondary">{{ $group->count() }}</span></h3>
    <div class="list-group mb-2">
        @foreach($group as $row)
            @php($a = $row['a'])
            <a href="{{ route('collection.my.show', $a) }}" class="list-group-item list-group-item-action py-3">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div class="min-w-0">
                        <div class="fw-semibold text-truncate"><x-customer-name :customer="$a->customer" field /></div>
                        <div class="small text-muted text-truncate">{{ $a->customer?->customer_code }} · {{ $a->customer?->address }}</div>
                        <div class="mt-1 d-flex flex-wrap gap-1">
                            @include('collection.partials.state-badge', ['state' => $row['state']])
                            <span class="badge bg-label-info">{{ $a->visitLabel() }}</span>
                            @if($row['pending'] > 0)<span class="badge bg-label-secondary">Setoran pending</span>@endif
                        </div>
                    </div>
                    <div class="text-end flex-shrink-0">
                        <div class="fw-bold">@rupiah($row['outstanding'])</div>
                        <small class="text-muted">{{ $a->billings->count() }} tagihan</small>
                    </div>
                </div>
            </a>
        @endforeach
    </div>
@empty
    <div class="card"><x-empty text="Tidak ada pelanggan yang perlu ditagih." /></div>
@endforelse

@include('collection.partials.select2')

@endsection
