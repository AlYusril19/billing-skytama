@extends('layouts.app')

@section('title', 'Tagihan Manual (Migrasi)')

@section('content')
@php($monthName = fn ($m) => $m ? \App\Services\Billing\ManualBillingService::monthLabel($m) : '-')

<x-page-header title="Tagihan Manual (Migrasi)"
               subtitle="Samakan tagihan bulan lama dengan data sebenarnya, per pelanggan. Tagihan berubah setelah disetujui superadmin / owner." />

<div class="row g-4 mb-4">
    <div class="{{ $canApprove ? 'col-lg-6' : 'col-12' }}">
        <x-card title="Perbaiki tagihan pelanggan" class="h-100">
            @if($closed)
                <div class="alert alert-warning mb-0" role="status">{{ $closed }}</div>
            @else
                <p class="small text-muted">
                    Pengajuan dibuka sampai <strong>{{ \Carbon\Carbon::parse($settings['submit_until'])->translatedFormat('d F Y') }}</strong>,
                    untuk tagihan sampai <strong>{{ $monthName($settings['max_month']) }}</strong>.
                </p>
                @include('collection.partials.select2')
                <form method="GET" action="{{ route('manual-billings.index') }}">
                    <label for="customer_id" class="form-label">Pelanggan</label>
                    <select name="customer_id" id="customer_id" class="form-select js-select2" required data-placeholder="Ketik nama, alias, kode, desa, atau No. HP…">
                        <option value=""></option>
                        @foreach($customers as $c)
                            <option value="{{ $c->id }}">{{ collect([$c->displayName(), $c->customer_code, $c->village, $c->phone])->filter()->implode(' · ') }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-primary mt-3">Buka tagihannya</button>
                </form>
            @endif
        </x-card>
    </div>
    @if($canApprove)
        <div class="col-lg-6">
            <x-card title="Batas waktu" class="h-100">
                <form method="POST" action="{{ route('manual-billings.settings') }}" novalidate>
                    @csrf
                    @method('PUT')
                    <div class="form-check form-switch mb-3">
                        <input type="checkbox" class="form-check-input" role="switch" id="enabled" name="enabled" value="1" @checked($errors->any() ? old('enabled') : $settings['enabled'])>
                        <label class="form-check-label" for="enabled">Buka tagihan manual</label>
                    </div>
                    <div class="row">
                        <div class="col-sm-6">
                            <x-form.input type="date" name="submit_until" label="Pengajuan terakhir" :value="$settings['submit_until']" help="Setelah tanggal ini, admin tidak bisa mengajukan lagi." />
                        </div>
                        <div class="col-sm-6">
                            <x-form.input type="month" name="max_month" label="Tagihan sampai bulan" :value="$settings['max_month']" help="Bulan sesudahnya tetap dihitung sistem." />
                        </div>
                    </div>
                    <button class="btn btn-outline-primary">Simpan batas</button>
                </form>
            </x-card>
        </div>
    @endif
</div>

<div class="d-flex flex-wrap gap-2 mb-3">
    @foreach(\App\Models\ManualBillingRequest::STATUSES + ['all' => 'Semua'] as $key => $label)
        <a href="{{ route('manual-billings.index', ['status' => $key]) }}" class="btn btn-sm {{ $status === $key ? 'btn-primary' : 'btn-outline-primary' }}"
           @if($status === $key) aria-current="page" @endif>
            {{ $label }}@if($key !== 'all') ({{ $counts[$key] ?? 0 }})@endif
        </a>
    @endforeach
</div>

<x-table>
    <caption class="visually-hidden">Pengajuan tagihan manual</caption>
    <thead>
        <tr>
            <th scope="col">Diajukan</th>
            <th scope="col">Pelanggan & alasan</th>
            <th scope="col">Perubahan</th>
            <th scope="col">Status</th>
            <th scope="col" class="text-end">Aksi</th>
        </tr>
    </thead>
    <tbody>
        @forelse($requests as $req)
            @php($conflict = $conflicts[$req->id] ?? null)
            <tr>
                <td class="small text-nowrap">
                    {{ $req->created_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}
                    <small class="d-block text-muted">{{ $req->requester?->name ?? '-' }}</small>
                </td>
                <td class="small" style="min-width: 180px; max-width: 280px;">
                    @if($req->customer && ! $req->customer->trashed())
                        <a href="{{ route('manual-billings.customer', $req->customer) }}" class="fw-semibold">{{ $req->customer->displayName() }}</a>
                    @else
                        <span class="fw-semibold">{{ $req->customer?->displayName() ?? '-' }}</span>
                    @endif
                    <span class="d-block">{{ $req->reason }}</span>
                </td>
                <td class="small" style="min-width: 300px;">
                    <ul class="ps-3 mb-0">
                        @foreach($req->items as $item)
                            <li>
                                {{ $monthName($item['month']) }} <span class="text-muted">({{ $item['service_number'] }})</span>:
                                @if($item['before'] && $item['before']['status'] !== 'cancelled') @rupiah($item['before']['total']) @else belum ditagih @endif →
                                @if($item['action'] === 'cancel')
                                    <span class="text-danger">tidak ditagih</span>
                                @else
                                    <strong>@rupiah($item['amount'])</strong>
                                    @if($item['paid_before'] > 0)<span class="d-block text-muted">Dibayar sebelum migrasi @rupiah($item['paid_before']), jadi tagihannya @rupiah(\App\Services\Billing\ManualBillingService::totalAfter($item))</span>@endif
                                    @if(($item['before']['paid'] ?? 0) > 0)<span class="d-block text-muted">Sudah dibayar di web @rupiah($item['before']['paid'])</span>@endif
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if($req->excess_to_deposit)<span class="d-block text-muted mt-1">Kelebihan bayar masuk saldo deposit.</span>@endif
                    @if($conflict)<span class="d-block text-danger mt-1">{{ $conflict }}</span>@endif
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
                        @unless($conflict)
                            <form action="{{ route('manual-billings.approve', $req) }}" method="POST" class="d-inline"
                                  onsubmit="return confirm('Setujui perubahan {{ count($req->items) }} bulan tagihan ini? Tagihan langsung berubah.')">
                                @csrf
                                <button class="btn btn-sm btn-success">Setujui<span class="visually-hidden"> tagihan manual {{ $req->customer?->name }}</span></button>
                            </form>
                        @endunless
                        <form action="{{ route('manual-billings.reject', $req) }}" method="POST" class="d-inline-flex gap-1 mt-1">
                            @csrf
                            <input name="decision_note" class="form-control form-control-sm" style="min-width: 120px" placeholder="Alasan tolak" required minlength="3" maxlength="500" aria-label="Alasan tolak tagihan manual {{ $req->customer?->name }}">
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
            <tr><td colspan="5"><x-empty text="Tidak ada pengajuan tagihan manual." /></td></tr>
        @endforelse
    </tbody>
</x-table>

{{ $requests->links() }}
@endsection
