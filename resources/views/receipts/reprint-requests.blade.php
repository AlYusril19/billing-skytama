@extends('layouts.app')

@section('title', 'Permintaan Cetak Ulang')

@section('content')

<x-page-header title="Permintaan Cetak Ulang Kwitansi"
               subtitle="Kasir, kolektif, dan petugas boleh cetak ulang sendiri maksimal {{ \App\Services\Receipts\ReceiptPrintGuard::LIMIT }}x di hari transaksi. Di luar itu harus disetujui di sini. Satu persetujuan berlaku untuk satu kali cetak.">
    <x-slot:actions>
        <x-live-indicator interval="20" />
    </x-slot:actions>
</x-page-header>

<div data-live-region="list">
<div class="d-flex flex-wrap gap-2 mb-3">
    @foreach(\App\Models\ReceiptReprintRequest::STATUSES + ['all' => 'Semua'] as $key => $label)
        <a href="{{ route('receipts.reprint-requests.index', ['status' => $key]) }}" class="btn btn-sm {{ $status === $key ? 'btn-primary' : 'btn-outline-primary' }}">
            {{ $label }}@if($key !== 'all') ({{ $counts[$key] ?? 0 }})@endif
        </a>
    @endforeach
</div>

<x-table>
    <caption class="visually-hidden">Permintaan cetak ulang kwitansi</caption>
    <thead>
        <tr>
            <th scope="col">Diajukan</th>
            <th scope="col">Kwitansi</th>
            <th scope="col">Peminta</th>
            <th scope="col">Alasan</th>
            <th scope="col">Status</th>
            <th scope="col" class="text-end">Aksi</th>
        </tr>
    </thead>
    <tbody>
        @forelse($requests as $req)
            <tr>
                <td class="small text-nowrap">{{ $req->created_at->format('d/m/Y H:i') }}</td>
                <td>
                    <span class="fw-semibold text-nowrap">{{ $req->receipt_number }}</span>
                    <small class="d-block text-muted">{{ $req->typeLabel() }} · {{ $req->customer_name ?? '-' }}</small>
                </td>
                <td class="small">{{ $req->requester?->name }}</td>
                <td class="small" style="max-width: 260px;">{{ $req->reason }}</td>
                <td>
                    <span class="badge bg-label-{{ ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'used' => 'secondary'][$req->status] ?? 'secondary' }}">{{ $req->statusLabel() }}</span>
                    @if($req->decider)
                        <small class="d-block text-muted">{{ $req->decider->name }} · {{ $req->decided_at?->format('d/m H:i') }}</small>
                    @endif
                    @if($req->decision_note)<small class="d-block">{{ $req->decision_note }}</small>@endif
                </td>
                <td class="text-end">
                    @if($req->status === 'pending')
                        <form action="{{ route('receipts.reprint-requests.approve', $req) }}" method="POST" class="d-inline">
                            @csrf
                            <button class="btn btn-sm btn-success">Setujui<span class="visually-hidden"> {{ $req->receipt_number }}</span></button>
                        </form>
                        <form action="{{ route('receipts.reprint-requests.reject', $req) }}" method="POST" class="d-inline-flex gap-1 mt-1">
                            @csrf
                            <input name="note" class="form-control form-control-sm" placeholder="Alasan tolak" aria-label="Alasan tolak {{ $req->receipt_number }}">
                            <button class="btn btn-sm btn-outline-danger">Tolak</button>
                        </form>
                    @else
                        -
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="6"><x-empty text="Tidak ada permintaan cetak ulang." /></td></tr>
        @endforelse
    </tbody>
</x-table>

{{ $requests->links() }}
</div>
@endsection
