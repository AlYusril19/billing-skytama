@extends('layouts.app')

@section('title', 'Riwayat Penagihan')

@section('content')

<x-page-header title="Riwayat Penagihan" subtitle="Pencapaian per periode, kunjungan, dan setoran Anda.">
    <x-slot:actions>
        <x-button.cancel :href="route('collection.my.index')">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<h2 class="h6">Pencapaian per periode</h2>
<div class="list-group mb-4">
    @forelse($achievements as $row)
        <div class="list-group-item">
            <div class="fw-semibold mb-1">{{ $row['period']->code }}</div>
            <div class="small text-muted mb-2">Tagihan @rupiah($row['responsibility']) · terkumpul @rupiah($row['collected'])</div>
            @include('collection.partials.target-bar', ['totals' => $row])
        </div>
    @empty
        <div class="list-group-item text-muted small">Belum ada riwayat.</div>
    @endforelse
</div>

<h2 class="h6">Kwitansi</h2>
<p class="small text-muted mb-2">Gunakan <strong>Cetak ulang</strong> bila kwitansi gagal tercetak atau pelanggan meminta salinan. Setiap cetak ulang tercatat.</p>
<div class="list-group mb-4">
    @forelse($kwitansi as $k)
        @php($total = $k->receipts->sum('amount'))
        @php($states = $k->receipts->pluck('status')->unique())
        <div class="list-group-item">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div class="min-w-0">
                    <div class="fw-semibold text-truncate"><x-customer-name :customer="$k->assignment?->customer" field /></div>
                    <div class="small text-muted">{{ $k->receipt_number }} · {{ $k->visited_at->format('d/m/Y H:i') }}</div>
                    <div class="mt-1 d-flex flex-wrap gap-1">
                        <span class="badge bg-label-{{ $k->status === 'collected' ? 'success' : 'warning' }}">{{ $k->status === 'collected' ? 'Lunas' : 'Sebagian' }}</span>
                        <span class="badge bg-label-{{ $states->contains('pending') ? 'warning' : ($states->contains('approved') ? 'success' : 'danger') }}">
                            {{ $states->contains('pending') ? 'Menunggu pengesahan' : ($states->contains('approved') ? 'Disahkan' : ($states->contains('cancelled') ? 'Dibatalkan' : 'Ditolak')) }}
                        </span>
                    </div>
                </div>
                <div class="text-end flex-shrink-0">
                    <div class="fw-bold text-nowrap">@rupiah($total)</div>
                    <a href="{{ route('collection.kwitansi', ['visit' => $k, 'ulang' => 1]) }}" class="btn btn-sm btn-outline-primary mt-1 text-nowrap">
                        <i class="bx bx-printer me-1" aria-hidden="true"></i>Cetak ulang
                    </a>
                </div>
            </div>
        </div>
    @empty
        <div class="list-group-item small text-muted">Belum ada kwitansi.</div>
    @endforelse
</div>

<h2 class="h6">Setoran terakhir</h2>
<ul class="list-group mb-4">
    @forelse($receipts as $r)
        <li class="list-group-item d-flex justify-content-between small">
            <span>{{ $r->billing?->customer_name }} · {{ $r->billing?->invoice_number }}<span class="d-block text-muted">{{ $r->received_at->format('d/m/Y') }}</span></span>
            <span class="text-end">@rupiah($r->amount)<span class="d-block badge bg-label-{{ \App\Models\CollectionReceipt::STATUS_COLORS[$r->status] }}">{{ \App\Models\CollectionReceipt::STATUSES[$r->status] }}</span></span>
        </li>
    @empty
        <li class="list-group-item small text-muted">Belum ada setoran.</li>
    @endforelse
</ul>

<h2 class="h6">Kunjungan terakhir</h2>
<ul class="list-group">
    @forelse($visits as $v)
        <li class="list-group-item small">
            <strong>{{ $v->assignment?->customer?->fieldName() }}</strong> · {{ $v->statusLabel() }} · {{ $v->visited_at->format('d/m/Y H:i') }}
            @if($v->reason)<span class="d-block text-muted">{{ $v->reason }}</span>@endif
        </li>
    @empty
        <li class="list-group-item small text-muted">Belum ada kunjungan.</li>
    @endforelse
</ul>

@endsection
