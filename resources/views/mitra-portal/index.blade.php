@extends('layouts.app')

@section('title', 'Dashboard Mitra')

@php
    $statusLabels = ['active' => 'Aktif', 'suspended' => 'Suspend', 'terminated' => 'Putus', 'pending' => 'Pending'];
    $state = $service->connection?->ipMonitorState() ?? 'not_monitored';
    $states = \App\Services\Network\ClientMonitoringService::STATES;
    $outstanding = $unpaid->sum(fn ($b) => $b->outstandingAmount());
    $overdue = $unpaid->filter->isOverdue();
    $nextDue = $unpaid->first();
    $shareColors = ['pending' => 'warning', 'paid' => 'success', 'cancelled' => 'secondary'];
@endphp

@section('content')

<x-page-header :title="$service->customer->name"
               :subtitle="'Mitra SKYTAMA · '.$service->customer->customer_code.' · '.($statusLabels[$service->status] ?? $service->status)" />

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Tagihan Belum Dibayar" :value="'Rp '.number_format($outstanding, 0, ',', '.')" icon="bx-receipt"
                :color="$overdue->isNotEmpty() ? 'danger' : ($unpaid->isNotEmpty() ? 'warning' : 'success')"
                :hint="$unpaid->isEmpty() ? 'Semua tagihan lunas' : $unpaid->count().' invoice'.($overdue->isNotEmpty() ? ', '.$overdue->count().' lewat jatuh tempo' : '')" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Jatuh Tempo Terdekat" :value="$nextDue?->due_date?->translatedFormat('d M Y') ?? '-'" icon="bx-calendar"
                :color="$nextDue?->isOverdue() ? 'danger' : 'primary'" :hint="$nextDue?->invoice_number" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Cashback Menunggu Cair" :value="'Rp '.number_format($sharePending, 0, ',', '.')" icon="bx-wallet" color="info"
                :hint="'Sudah cair '.now()->year.': Rp '.number_format($sharePaidYear, 0, ',', '.')" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Koneksi · {{ $service->bandwidthLabel() ?? '-' }}" :value="$states[$state] ?? $state" icon="bx-pulse"
                :color="$state === 'online' ? 'success' : ($state === 'down' ? 'danger' : 'secondary')"
                :hint="$service->connection?->ip_address" />
    </div>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <x-card title="Tagihan belum dibayar" subtitle="Lakukan transfer ke rekening resmi SKYTAMA, lalu kirim konfirmasi pembayaran melalui tombol Bayar." class="mb-4">
            <x-table>
                <caption class="visually-hidden">Tagihan belum dibayar</caption>
                <thead><tr><th scope="col">Invoice</th><th scope="col">Pemakaian</th><th scope="col">Jatuh tempo</th><th scope="col" class="text-end">Sisa</th><th scope="col"></th></tr></thead>
                <tbody>
                    @forelse($unpaid as $invoice)
                        <tr>
                            <td><a href="{{ route('mitra-portal.billings.show', $invoice) }}" class="fw-semibold">{{ $invoice->invoice_number }}</a></td>
                            <td>{{ $invoice->period_start?->translatedFormat('F Y') }}</td>
                            <td class="{{ $invoice->isOverdue() ? 'text-danger fw-semibold' : '' }}">
                                {{ $invoice->due_date?->format('d/m/Y') }}
                                @if($invoice->isOverdue())<small class="d-block">lewat jatuh tempo</small>@endif
                            </td>
                            <td class="text-end fw-semibold">@rupiah($invoice->outstandingAmount())</td>
                            <td class="text-end">
                                @if(in_array($invoice->id, $pendingIds, true))
                                    <span class="badge bg-label-warning">Bukti sedang dicek</span>
                                @else
                                    <a href="{{ route('mitra-portal.billings.show', $invoice) }}#bayar" class="btn btn-sm btn-primary">Bayar</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-empty text="Tidak ada tagihan yang belum dibayar." /></td></tr>
                    @endforelse
                </tbody>
            </x-table>
            @if($lastPaid)
                <p class="small text-muted mb-0 mt-3">Pembayaran terakhir: {{ $lastPaid->invoice_number }} lunas {{ $lastPaid->paid_at?->format('d/m/Y') }}.
                    <a href="{{ route('mitra-portal.billings.index') }}">Semua tagihan</a></p>
            @endif
        </x-card>

        <x-card title="Konfirmasi pembayaran terbaru" class="mb-4">
            <x-table>
                <caption class="visually-hidden">Konfirmasi pembayaran terbaru</caption>
                <thead><tr><th scope="col">Invoice</th><th scope="col">Transfer</th><th scope="col" class="text-end">Nominal</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    @forelse($confirmations as $c)
                        <tr>
                            <td><a href="{{ route('mitra-portal.billings.show', $c->billing_id) }}">{{ $c->billing?->invoice_number }}</a></td>
                            <td class="small">{{ $c->transfer_date->format('d/m/Y') }} · {{ $c->senderLabel() }}</td>
                            <td class="text-end">@rupiah($c->amount)</td>
                            <td><span class="badge bg-label-{{ $c->statusColor() }}">{{ $c->statusLabel() }}</span>
                                @if($c->decision_note)<small class="d-block text-muted">{{ $c->decision_note }}</small>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><x-empty text="Belum ada konfirmasi pembayaran." /></td></tr>
                    @endforelse
                </tbody>
            </x-table>
        </x-card>
    </div>

    <div class="col-xl-4">
        <x-card title="Rekening pembayaran SKYTAMA" class="mb-4">
            @forelse($accounts as $account)
                <div class="{{ $loop->last ? '' : 'mb-3 pb-3 border-bottom' }}">
                    <div class="fw-semibold">{{ $account->bankLabel() }}{{ $account->label ? ' · '.$account->label : '' }}</div>
                    <div class="fs-5 font-monospace">{{ $account->account_number }}</div>
                    <small class="text-muted">a.n. {{ $account->account_name }}</small>
                </div>
            @empty
                <p class="text-muted small mb-0">Hubungi admin SKYTAMA untuk nomor rekening.</p>
            @endforelse
        </x-card>

        <x-card title="Pertanyaan tagihan" class="mb-4">
            @forelse($comments as $comment)
                <a href="{{ route('mitra-portal.billings.show', $comment->commentable_id) }}#komentar-{{ $comment->id }}" class="d-block text-body {{ $loop->last ? '' : 'mb-3 pb-3 border-bottom' }}">
                    <small class="text-muted d-block">{{ $comment->user?->name ?? '-' }} · {{ $comment->commentable?->invoice_number }} · {{ $comment->created_at->diffForHumans() }}</small>
                    <span class="small">{{ \Illuminate\Support\Str::limit($comment->trashed() ? 'Pesan dihapus' : $comment->body, 120) }}</span>
                </a>
            @empty
                <p class="text-muted small mb-0">Belum ada pertanyaan. Klarifikasi tagihan dapat diajukan melalui halaman invoice.</p>
            @endforelse
            <a href="{{ route('mitra-portal.discussions') }}" class="btn btn-sm btn-outline-primary mt-3">Lihat semua pertanyaan</a>
        </x-card>

        <x-card title="Cashback terbaru">
            @forelse($shares as $share)
                <div class="d-flex justify-content-between small {{ $loop->last ? '' : 'mb-2' }}">
                    <span>{{ $share->invoice_number }}<small class="d-block text-muted">cair {{ $share->payout_date->format('d/m/Y') }}</small></span>
                    <span class="text-end">@rupiah($share->amount)<span class="badge bg-label-{{ $shareColors[$share->status] ?? 'secondary' }} d-block">{{ $share->statusLabel() }}</span></span>
                </div>
            @empty
                <p class="text-muted small mb-0">Belum ada cashback.</p>
            @endforelse
        </x-card>
    </div>
</div>

@endsection
