@extends('layouts.app')

@section('title', 'Pengajuan Take Down')

@section('content')

<x-page-header title="Pengajuan Take Down Tagihan"
               subtitle="{{ $canApprove ? 'Tagihan salah yang diajukan operator. Belum ada yang berubah sampai Anda menyetujuinya.' : 'Pengajuan Anda. Tagihan baru berubah setelah disetujui admin.' }}">
    <x-slot:actions>
        <x-live-indicator interval="20" />
    </x-slot:actions>
</x-page-header>

<div data-live-region="list">
<div class="d-flex flex-wrap gap-2 mb-3">
    @foreach(\App\Models\BillingTakedownRequest::STATUSES + ['all' => 'Semua'] as $key => $label)
        <a href="{{ route('billing-takedowns.index', ['status' => $key]) }}" class="btn btn-sm {{ $status === $key ? 'btn-primary' : 'btn-outline-primary' }}"
           @if($status === $key) aria-current="page" @endif>
            {{ $label }}@if($key !== 'all') ({{ $counts[$key] ?? 0 }})@endif
        </a>
    @endforeach
</div>

<x-table>
    <caption class="visually-hidden">Pengajuan take down tagihan</caption>
    <thead>
        <tr>
            <th scope="col">Diajukan</th>
            <th scope="col">Tagihan & pelanggan</th>
            <th scope="col">Alasan & dampak</th>
            <th scope="col">Status</th>
            <th scope="col" class="text-end">Aksi</th>
        </tr>
    </thead>
    <tbody>
        @forelse($requests as $req)
            @php($plan = $plans[$req->id] ?? null)
            <tr>
                <td class="small text-nowrap">
                    {{ $req->created_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}
                    <small class="d-block text-muted">{{ $req->requester?->name ?? '-' }}</small>
                </td>
                <td>
                    <a href="{{ route('billings.show', $req->billing_id) }}" class="fw-semibold text-nowrap">{{ $req->invoice_number }}</a>
                    <small class="d-block text-muted">{{ $req->customer?->displayName() ?? '-' }}</small>
                </td>
                <td class="small" style="min-width: 260px; max-width: 420px;">
                    <span class="fw-semibold d-block">{{ $req->actionLabel() }}</span>
                    {{ $req->reason }}
                    @if($plan && $plan['block'])
                        <span class="d-block text-danger mt-1">{{ $plan['block'] }}</span>
                    @elseif($plan)
                        <ul class="ps-3 mb-0 mt-1 text-muted">
                            @foreach($plan['items'] as $item)
                                <li>{{ $item['invoice_number'] ?? 'Tagihan baru '.$item['period_code'] }}:
                                    @rupiah($item['before']) →
                                    @if($item['cancelled'])<span class="text-danger">dibatalkan</span>@else<strong>@rupiah($item['after'])</strong> ({{ $item['package_after'] }})@endif
                                </li>
                            @endforeach
                            @if($req->action === 'correct')
                                <li>Aktivasi {{ \Carbon\Carbon::parse($req->payload['activation_date'])->format('d/m/Y') }}, {{ lcfirst(\App\Models\CustomerService::BILLING_TERMS[$req->payload['billing_term']] ?? '-') }}</li>
                            @endif
                        </ul>
                    @else
                        <span class="d-block text-muted mt-1">@rupiah($req->total_before) → @rupiah($req->total_after)</span>
                    @endif
                </td>
                <td>
                    <span class="badge bg-label-{{ $req->statusColor() }}">{{ $req->statusLabel() }}</span>
                    @if($req->decider)
                        <small class="d-block text-muted">{{ $req->decider->name }} · {{ $req->decided_at?->timezone('Asia/Jakarta')->format('d/m H:i') }}</small>
                    @endif
                    @if($req->decision_note)<small class="d-block">{{ $req->decision_note }}</small>@endif
                </td>
                <td class="text-end">
                    @if($req->status === 'pending' && $canApprove)
                        @if($plan && ! $plan['block'])
                            <form action="{{ route('billing-takedowns.approve', $req) }}" method="POST" class="d-inline"
                                  onsubmit="return confirm('Setujui take down {{ $req->invoice_number }}? Dampaknya tertulis di kolom Alasan & dampak.')">
                                @csrf
                                <input type="hidden" name="expected_after" value="{{ $plan['total_after'] }}">
                                <button class="btn btn-sm btn-danger">Setujui<span class="visually-hidden"> take down {{ $req->invoice_number }}</span></button>
                            </form>
                        @endif
                        <form action="{{ route('billing-takedowns.reject', $req) }}" method="POST" class="d-inline-flex gap-1 mt-1">
                            @csrf
                            <input name="decision_note" class="form-control form-control-sm" placeholder="Alasan tolak" required minlength="3" maxlength="500" aria-label="Alasan tolak take down {{ $req->invoice_number }}">
                            <button class="btn btn-sm btn-outline-secondary">Tolak</button>
                        </form>
                    @elseif($req->status === 'pending')
                        <small class="text-muted">Menunggu admin</small>
                    @else
                        -
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="5"><x-empty text="Tidak ada pengajuan take down." /></td></tr>
        @endforelse
    </tbody>
</x-table>

{{ $requests->links() }}
</div>
@endsection
