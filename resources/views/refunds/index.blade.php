@extends('layouts.app')

@section('title', 'Refund Pelanggan')

@section('content')

<x-page-header title="Refund Pelanggan" subtitle="Layanan diputus: sisa saldo dan hari yang sudah dibayar tetapi tidak terpakai dikembalikan ke pelanggan." />

<div class="row g-4 mb-4">
    <div class="col-sm-6 col-lg-4">
        <x-card>
            <p class="text-muted small mb-1">Menunggu dibayar</p>
            <p class="h4 mb-0">@rupiah($summary['pending_amount'])</p>
            <small class="text-muted">{{ $summary['pending_count'] }} refund</small>
        </x-card>
    </div>
</div>

@if($errors->any())
    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
@endif

<x-filter :action="route('refunds.index')">
    <x-form.search label="Cari" placeholder="No. refund, nama / kode customer" col="col-md-5" />
    <div class="col-md-3">
        <label for="filter-status" class="form-label">Status</label>
        <select id="filter-status" name="status" class="form-select">
            <option value="">Semua</option>
            @foreach($statuses as $value => $label)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
</x-filter>

<x-table>
    <caption class="visually-hidden">Daftar refund pelanggan</caption>
    <thead>
        <tr>
            <th scope="col">No. Refund</th>
            <th scope="col">Customer</th>
            <th scope="col">Alasan</th>
            <th scope="col" class="text-end">Nominal</th>
            <th scope="col">Status</th>
        </tr>
    </thead>
    <tbody>
        @forelse($refunds as $refund)
            <tr>
                <td>
                    <span class="fw-semibold">{{ $refund->refund_number }}</span>
                    <small class="text-muted d-block">{{ $refund->created_at->format('d/m/Y') }}</small>
                </td>
                <td>
                    @can('deposits.view')
                    <a href="{{ route('customers.deposits', $refund->customer_id) }}">{{ $refund->customer?->name }}</a>
                    @else
                    {{ $refund->customer?->name }}
                    @endcan
                    <small class="text-muted d-block">{{ $refund->customer?->customer_code }}@if($refund->service) · {{ $refund->service->service_number }} ({{ $refund->service->billingTermLabel() }})@endif</small>
                </td>
                <td class="small">{{ $refund->reason }}</td>
                <td class="text-end text-nowrap fw-semibold">@rupiah($refund->amount)</td>
                <td>
                    <span class="badge bg-label-{{ ['pending' => 'warning', 'paid' => 'success', 'cancelled' => 'secondary'][$refund->status] ?? 'secondary' }}">{{ $refund->statusLabel() }}</span>
                    @if($refund->status === 'paid')
                        <small class="text-muted d-block">{{ $refund->paid_date?->format('d/m/Y') }} · {{ $methods[$refund->payment_method] ?? $refund->payment_method }}@if($refund->reference_number) · {{ $refund->reference_number }}@endif
                            @if($refund->sourceLabel())<span class="d-block">dari {{ $refund->sourceLabel() }}</span>@endif
                            @if($refund->proof_path)<x-proof-link :href="route('money-proof', 'refund-layanan-'.$refund->id)" :path="$refund->proof_path" :title="'Bukti refund '.$refund->refund_number">Lihat bukti</x-proof-link>@endif</small>
                        <span class="d-block mt-1">@include('payment-cancellations._button', ['jenis' => 'refund-layanan', 'id' => $refund->id])</span>
                    @elseif($refund->status === 'cancelled')
                        <small class="text-muted d-block">{{ $refund->cancel_reason }}</small>
                    @endif
                </td>
            </tr>
            @if($refund->isPending())
            @can('deposits.refund')
            <tr>
                <td colspan="5" class="bg-body-tertiary">
                    <div class="d-flex flex-wrap gap-3 align-items-end">
                        <form action="{{ route('refunds.pay', $refund) }}" method="POST" id="refund-pay-{{ $refund->id }}" enctype="multipart/form-data" class="d-flex flex-wrap gap-2 align-items-end"
                              onsubmit="return confirm('Bayar refund {{ $refund->refund_number }} Rp {{ number_format((float) $refund->amount, 0, ',', '.') }}?')">
                            @csrf
                            <div>
                                <label class="form-label small mb-0" for="paid-date-{{ $refund->id }}">Tanggal bayar</label>
                                <input type="date" id="paid-date-{{ $refund->id }}" name="paid_date" value="{{ now()->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}" class="form-control form-control-sm" required>
                            </div>
                            <div>
                                <label class="form-label small mb-0" for="method-{{ $refund->id }}">Metode</label>
                                <select id="method-{{ $refund->id }}" name="payment_method" class="form-select form-select-sm" required>
                                    @foreach($methods as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="form-label small mb-0" for="ref-{{ $refund->id }}">Referensi</label>
                                <input type="text" id="ref-{{ $refund->id }}" name="reference_number" maxlength="100" class="form-control form-control-sm" placeholder="opsional">
                            </div>
                            @include('finance._source-fields', ['form' => 'refund-pay-'.$refund->id, 'small' => true])
                            <button type="submit" class="btn btn-sm btn-success"><i class="bx bx-money-withdraw me-1" aria-hidden="true"></i>Bayar Refund</button>
                        </form>
                        <form action="{{ route('refunds.cancel', $refund) }}" method="POST" class="d-flex gap-2 align-items-end ms-lg-auto">
                            @csrf
                            <div>
                                <label class="form-label small mb-0" for="cancel-{{ $refund->id }}">Alasan batal</label>
                                <input type="text" id="cancel-{{ $refund->id }}" name="cancel_reason" maxlength="255" class="form-control form-control-sm" required placeholder="mis. saldo dipakai pasang lagi">
                            </div>
                            <button type="submit" class="btn btn-sm btn-outline-danger">Batalkan</button>
                        </form>
                    </div>
                </td>
            </tr>
            @endcan
            @endif
        @empty
            <tr><td colspan="5"><x-empty text="Belum ada refund." /></td></tr>
        @endforelse
    </tbody>
</x-table>

<div class="mt-3">{{ $refunds->links() }}</div>

@endsection
