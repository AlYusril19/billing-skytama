@extends('layouts.app')

@section('title', 'Pembatalan Transaksi')

@section('content')

<x-page-header title="Pembatalan Transaksi"
               subtitle="Uang masuk atau keluar yang salah catat. Pelanggan biasa langsung dibatalkan admin; transaksi mitra menunggu persetujuan superadmin / owner.">
    <x-slot:actions>
        <x-live-indicator interval="20" />
    </x-slot:actions>
</x-page-header>

<div data-live-region="list">
<div class="d-flex flex-wrap gap-2 mb-3">
    @foreach(\App\Models\PaymentCancellation::STATUSES + ['all' => 'Semua'] as $key => $label)
        <a href="{{ route('payment-cancellations.index', ['status' => $key]) }}" class="btn btn-sm {{ $status === $key ? 'btn-primary' : 'btn-outline-primary' }}"
           @if($status === $key) aria-current="page" @endif>
            {{ $label }}@if($key !== 'all') ({{ $counts[$key] ?? 0 }})@endif
        </a>
    @endforeach
</div>

<x-table>
    <caption class="visually-hidden">Permintaan pembatalan transaksi</caption>
    <thead>
        <tr>
            <th scope="col">Diajukan</th>
            <th scope="col">Transaksi & pelanggan</th>
            <th scope="col" class="text-end">Nominal</th>
            <th scope="col">Alasan & dampak</th>
            <th scope="col">Status</th>
            <th scope="col" class="text-end">Aksi</th>
        </tr>
    </thead>
    <tbody>
        @forelse($requests as $req)
            <tr>
                <td class="small text-nowrap">
                    {{ $req->created_at->format('d/m/Y H:i') }}
                    <small class="d-block text-muted">{{ $req->requester?->name ?? '-' }}</small>
                </td>
                <td>
                    <small class="d-block text-muted">{{ $req->kindLabel() }}</small>
                    @if($req->billing_id && auth()->user()->can('billings.view'))
                        <a href="{{ route('billings.show', $req->billing_id) }}" class="fw-semibold text-nowrap">{{ $req->invoice_number }}</a>
                    @else
                        <span class="fw-semibold text-nowrap">{{ $req->invoice_number ?? '-' }}</span>
                    @endif
                    <small class="d-block text-muted">{{ $req->customer?->name ?? '-' }}</small>
                    <small class="d-block text-muted">{{ $req->methodLabel() }} · {{ $req->payment_date->format('d/m/Y') }}</small>
                </td>
                <td class="text-end text-nowrap">@rupiah($req->amount)</td>
                <td class="small" style="max-width: 320px;">
                    {{ $req->reason }}
                    @if($plan = $plans[$req->id] ?? null)
                        <ul class="ps-3 mb-0 mt-1 text-muted">
                            @foreach($plan->effects() as $effect)<li>{{ $effect }}</li>@endforeach
                        </ul>
                        @if($plan->block)<span class="d-block text-danger mt-1">{{ $plan->block }}</span>@endif
                    @elseif($req->status === 'pending')
                        <span class="d-block text-danger mt-1">Transaksinya sudah tidak ada; tolak permintaan ini.</span>
                    @endif
                </td>
                <td>
                    <span class="badge bg-label-{{ $req->statusColor() }}">{{ $req->statusLabel() }}</span>
                    @if($req->decider)
                        <small class="d-block text-muted">{{ $req->decider->name }} · {{ $req->decided_at?->format('d/m H:i') }}</small>
                    @endif
                    @if($req->decision_note)<small class="d-block">{{ $req->decision_note }}</small>@endif
                </td>
                <td class="text-end">
                    @if(in_array($req->id, $decidable, true))
                        <form action="{{ route('payment-cancellations.approve', $req) }}" method="POST" class="d-inline"
                              onsubmit="return confirm('Batalkan {{ $req->kindLabel() }} {{ addslashes((string) $req->invoice_number) }} sebesar Rp{{ number_format((float) $req->amount, 0, ',', '.') }}? Dampaknya tertulis di kolom Alasan & dampak.')">
                            @csrf
                            <button class="btn btn-sm btn-danger">Setujui<span class="visually-hidden"> pembatalan {{ $req->invoice_number }}</span></button>
                        </form>
                        <form action="{{ route('payment-cancellations.reject', $req) }}" method="POST" class="d-inline-flex gap-1 mt-1">
                            @csrf
                            <input name="decision_note" class="form-control form-control-sm" placeholder="Alasan tolak" required aria-label="Alasan tolak pembatalan {{ $req->invoice_number }}">
                            <button class="btn btn-sm btn-outline-secondary">Tolak</button>
                        </form>
                    @elseif($req->status === 'pending')
                        <small class="text-muted">Menunggu superadmin / owner</small>
                    @else
                        -
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="6"><x-empty text="Tidak ada permintaan pembatalan." /></td></tr>
        @endforelse
    </tbody>
</x-table>

{{ $requests->links() }}
</div>
@endsection
