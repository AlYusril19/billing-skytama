@extends('layouts.app')

@section('title', 'Pengesahan Setoran')

@section('content')

<x-page-header title="Pengesahan Setoran Kolektif" subtitle="Setoran petugas baru menjadi pembayaran (dan mengubah status tagihan) setelah disahkan.">
    <x-slot:actions>
        <x-live-indicator interval="20" />
    </x-slot:actions>
</x-page-header>

<div data-live-region="list">
<div class="d-flex flex-wrap gap-2 mb-3">
    @foreach(\App\Models\CollectionReceipt::STATUSES as $key => $label)
        <a href="{{ route('collection.receipts.index', ['status' => $key]) }}" class="btn btn-sm {{ $status === $key ? 'btn-primary' : 'btn-outline-primary' }}">
            {{ $label }}@if($key === 'pending') ({{ $pendingCount }} · @rupiah($pendingTotal))@endif
        </a>
    @endforeach
</div>

<x-table>
    <caption class="visually-hidden">Setoran kolektif: {{ \App\Models\CollectionReceipt::STATUSES[$status] }}</caption>
    <thead>
        <tr>
            <th>#</th><th>Pelanggan / Invoice</th><th>Petugas</th><th>Diterima</th><th class="text-end">Nominal</th><th>Bukti</th>
            <th>{{ $status === 'pending' ? 'Aksi' : 'Diproses' }}</th>
        </tr>
    </thead>
    <tbody>
        @forelse($receipts as $r)
            <tr>
                <td>{{ $r->id }}</td>
                <td>
                    <span class="fw-semibold"><x-customer-name :customer="$r->billing?->customer" :name="$r->billing?->customer_name" /></span>
                    <small class="d-block text-muted">{{ $r->billing?->invoice_number }} · {{ $r->assignment?->village_name }}</small>
                    @if($r->notes)<small class="d-block">{{ $r->notes }}</small>@endif
                </td>
                <td class="small">{{ $r->collector?->name }}</td>
                <td class="small text-nowrap">{{ $r->received_at->format('d/m/Y') }}<span class="d-block text-muted">{{ \App\Models\CollectionReceipt::METHODS[$r->payment_method] ?? $r->payment_method }}</span>@if($r->device_recorded_at)<span class="d-block text-muted" title="Dicatat offline di HP petugas, diterima server {{ $r->created_at->format('d/m/Y H:i') }}"><i class="bx bx-mobile-alt" aria-hidden="true"></i> HP {{ $r->device_recorded_at->format('d/m H:i') }}</span>@endif @if($r->visit_id)<a href="{{ route('collection.kwitansi', $r->visit_id) }}" target="_blank" rel="noopener" class="d-block">Kwitansi</a>@endif</td>
                <td class="text-end text-nowrap fw-semibold">@rupiah($r->amount)</td>
                <td>@if($r->proof_path)<a href="{{ route('collection.receipts.proof', $r) }}" target="_blank" rel="noopener">Lihat</a>@else - @endif</td>
                <td>
                    @if($r->status === 'pending')
                        @can('collection.approve-payment')
                            @if($r->collector_user_id === auth()->id())
                                <small class="text-muted">Setoran Anda sendiri — disahkan user lain.</small>
                            @else
                                <form action="{{ route('collection.receipts.approve', $r) }}" method="POST" class="d-inline" onsubmit="return confirm('Sahkan setoran Rp{{ number_format((float) $r->amount, 0, ',', '.') }}' + (this.cash_account_id ? ' ke ' + this.cash_account_id.selectedOptions[0].text : '') + '? Pembayaran akan dicatat ke tagihan.')">
                                    @csrf
                                    @if($r->payment_method === 'cash')
                                        <select name="cash_account_id" class="form-select form-select-sm d-inline-block w-auto" aria-label="Kas penerima setoran {{ $r->id }}">
                                            @foreach($cashAccounts as $cash)<option value="{{ $cash->id }}" @selected($cash->is_default)>{{ $cash->name }}</option>@endforeach
                                        </select>
                                    @endif
                                    <button class="btn btn-sm btn-success">Sahkan</button>
                                </form>
                                <form action="{{ route('collection.receipts.reject', $r) }}" method="POST" class="d-inline-flex gap-1 mt-1">
                                    @csrf
                                    <input name="review_note" class="form-control form-control-sm" placeholder="Alasan tolak" required aria-label="Alasan tolak setoran {{ $r->id }}">
                                    <button class="btn btn-sm btn-outline-danger">Tolak</button>
                                </form>
                            @endif
                        @endcan
                    @else
                        <small>{{ $r->reviewer?->name }} · {{ $r->reviewed_at?->format('d/m/Y H:i') }}</small>
                        @if($r->review_note)<small class="d-block text-muted">{{ $r->review_note }}</small>@endif
                        @if($r->payment_id)<small class="d-block text-success">Payment #{{ $r->payment_id }}</small>
                            @if(\App\Services\Payment\PaymentCancellationService::canRequest(auth()->user()))
                                <a href="{{ route('payments.cancel', $r->payment_id) }}" class="btn btn-sm btn-outline-danger mt-1"><i class="bx bx-x-circle me-1" aria-hidden="true"></i>Batalkan</a>
                            @endif
                        @endif
                    @endif
                    <x-comment-link :subject="$r" label="Diskusi setoran" class="mt-1" />
                </td>
            </tr>
        @empty
            <tr><td colspan="7"><x-empty text="Tidak ada setoran." /></td></tr>
        @endforelse
    </tbody>
</x-table>

<div class="mt-3">{{ $receipts->links() }}</div>
</div>

@endsection
