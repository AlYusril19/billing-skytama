@extends('layouts.app')

@section('title', 'Sinkronisasi Offline Kolektif')

@section('content')

<x-page-header title="Sinkronisasi Offline Kolektif" subtitle="Status app offline tiap petugas & transaksi yang perlu diperiksa. Konflik tidak pernah mengubah tagihan atau membuat setoran.">
    <x-slot:actions>
        <x-live-indicator interval="20" />
    </x-slot:actions>
</x-page-header>

<div data-live-region="sync">
<h2 class="h6">Status petugas</h2>
<x-table>
    <caption class="visually-hidden">Status sinkronisasi per petugas</caption>
    <thead>
        <tr>
            <th>Petugas</th><th>Unduhan data terakhir</th><th>Transaksi terakhir diterima</th><th>Sinkron penuh terakhir</th>
            <th class="text-center">Antrean di HP</th><th class="text-center">Gagal</th><th class="text-center">Perlu diperiksa</th><th class="text-center">Diterima hari ini</th>
        </tr>
    </thead>
    <tbody>
        @forelse($board as $row)
            <tr>
                <td>
                    <span class="fw-semibold">{{ $row['name'] }}</span>
                    @unless($row['is_active'])<span class="badge bg-label-secondary ms-1">Nonaktif</span>@endunless
                    <small class="d-block text-muted">{{ $row['team'] ?? 'Tanpa tim' }}@if($row['app_version']) · app {{ $row['app_version'] }}@endif</small>
                    @if($row['display_mode'] === 'app')
                        <span class="badge bg-label-success">APK</span>
                    @elseif($row['display_mode'] === 'standalone')
                        <span class="badge bg-label-success">Aplikasi terpasang</span>
                    @elseif($row['storage_unsafe'])
                        <span class="badge bg-label-danger" title="Penyimpanan tidak permanen (mis. mode Penyamaran). Catatan offline bisa hilang saat tab ditutup; app memblokir pencatatan offline.">Tab browser · penyimpanan tidak permanen</span>
                    @elseif($row['display_mode'] === 'browser')
                        <span class="badge bg-label-warning">Tab browser</span>
                    @endif
                </td>
                <td class="small text-nowrap">{{ $row['last_snapshot_at']?->format('d/m/Y H:i') ?? 'Belum pernah' }}</td>
                <td class="small text-nowrap">{{ $row['last_sync_at']?->format('d/m/Y H:i') ?? '-' }}</td>
                <td class="small text-nowrap">
                    {{ $row['last_success_at']?->format('d/m/Y H:i') ?? '-' }}
                    @if($row['last_heartbeat_at'])<small class="d-block text-muted">dilaporkan {{ $row['last_heartbeat_at']->diffForHumans() }}</small>@endif
                </td>
                <td class="text-center">@if($row['pending_count'] > 0)<span class="badge bg-label-warning">{{ $row['pending_count'] }}</span>@else 0 @endif</td>
                <td class="text-center">@if($row['failed_count'] > 0)<span class="badge bg-label-danger">{{ $row['failed_count'] }}</span>@else 0 @endif</td>
                <td class="text-center">
                    @if($row['open_conflicts'] > 0)
                        <a href="{{ route('collection.sync.index', ['status' => 'open', 'petugas' => $row['user_id']]) }}" class="badge bg-danger">{{ $row['open_conflicts'] }}</a>
                    @else 0 @endif
                </td>
                <td class="text-center">{{ $row['accepted_today'] }}</td>
            </tr>
        @empty
            <tr><td colspan="8"><x-empty text="Belum ada petugas kolektif." /></td></tr>
        @endforelse
    </tbody>
</x-table>
<p class="small text-muted mt-2">"Antrean di HP" & "Gagal" adalah laporan terakhir dari perangkat petugas; angka sebenarnya bisa berubah sampai HP online kembali.</p>

<h2 class="h6 mt-4" id="konflik">Transaksi perlu diperiksa</h2>
<div class="d-flex flex-wrap gap-2 mb-3">
    @foreach(['open' => 'Belum diperiksa ('.$openCount.')', 'resolved' => 'Sudah diperiksa', 'all' => 'Semua'] as $key => $label)
        <a href="{{ route('collection.sync.index', ['status' => $key] + (request('petugas') ? ['petugas' => request('petugas')] : [])) }}#konflik" class="btn btn-sm {{ $state === $key ? 'btn-primary' : 'btn-outline-primary' }}">{{ $label }}</a>
    @endforeach
    @if(request('petugas'))
        <a href="{{ route('collection.sync.index', ['status' => $state]) }}#konflik" class="btn btn-sm btn-outline-secondary">Semua petugas</a>
    @endif
</div>

<x-table>
    <caption class="visually-hidden">Transaksi offline yang masuk pemeriksaan</caption>
    <thead>
        <tr><th>#</th><th>Petugas / Pelanggan</th><th>Transaksi</th><th>Waktu</th><th>Masalah</th><th>Pemeriksaan</th></tr>
    </thead>
    <tbody>
        @forelse($conflicts as $c)
            @php($p = $c->payload ?? [])
            <tr>
                <td>{{ $c->id }}</td>
                <td>
                    <span class="fw-semibold">{{ $c->user?->name }}</span>
                    <small class="d-block">{{ $c->assignment?->customer?->name ?? 'Penugasan #'.$c->assignment_id }}</small>
                    @if($c->assignment?->customer)<small class="d-block text-muted">{{ $c->assignment->customer->customer_code }}</small>@endif
                </td>
                <td class="small">
                    @if($c->outcome === 'paid')
                        <span class="fw-semibold">Setoran @rupiah($c->amount)</span>
                        <span class="d-block text-muted">{{ \App\Models\CollectionReceipt::METHODS[$p['payment_method'] ?? ''] ?? ($p['payment_method'] ?? '') }} · terima {{ $p['received_at'] ?? '-' }}</span>
                    @else
                        <span class="fw-semibold">Kunjungan: {{ \App\Models\CollectionVisit::NOT_PAID_STATUSES[$p['status'] ?? ''] ?? ($p['status'] ?? '-') }}</span>
                    @endif
                    @if(! empty($p['reason']))<span class="d-block">Alasan: {{ $p['reason'] }}</span>@endif
                    @if(! empty($p['promised_date']))<span class="d-block">Janji bayar: {{ $p['promised_date'] }}</span>@endif
                    @if(! empty($p['notes']))<span class="d-block text-muted">{{ $p['notes'] }}</span>@endif
                    @if($c->proof_path)<x-proof-link :href="route('collection.sync.proof', $c)" :path="$c->proof_path" title="Foto bukti" class="d-block">Foto bukti</x-proof-link>@endif
                </td>
                <td class="small text-nowrap">
                    <span class="d-block" title="Waktu pencatatan di HP petugas"><i class="bx bx-mobile-alt" aria-hidden="true"></i> {{ $c->device_recorded_at?->format('d/m/Y H:i') }}</span>
                    <span class="d-block text-muted" title="Waktu diterima server"><i class="bx bx-server" aria-hidden="true"></i> {{ $c->received_at?->format('d/m/Y H:i') }}</span>
                </td>
                <td class="small"><span class="badge bg-label-danger">{{ $c->conflictLabel() }}</span><span class="d-block mt-1">{{ $c->message }}</span></td>
                <td class="small" style="min-width: 220px">
                    @if($c->resolved_at)
                        <span class="badge bg-label-success">{{ \App\Models\CollectionSyncItem::RESOLUTIONS[$c->resolution] ?? $c->resolution }}</span>
                        <span class="d-block">{{ $c->resolution_note }}</span>
                        <span class="d-block text-muted">{{ $c->resolver?->name }} · {{ $c->resolved_at->format('d/m/Y H:i') }}</span>
                    @else
                        @can('collection.approve-payment')
                            <form action="{{ route('collection.sync.resolve', $c) }}" method="POST" class="d-flex flex-column gap-1">
                                @csrf
                                <select name="resolution" class="form-select form-select-sm" aria-label="Hasil pemeriksaan konflik {{ $c->id }}">
                                    @foreach(\App\Models\CollectionSyncItem::RESOLUTIONS as $key => $label)
                                        <option value="{{ $key }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                                <input name="resolution_note" class="form-control form-control-sm" placeholder="Catatan (mis. uang dikembalikan / dicatat manual)" required maxlength="500" aria-label="Catatan pemeriksaan konflik {{ $c->id }}">
                                <button class="btn btn-sm btn-outline-primary">Tandai diperiksa</button>
                            </form>
                        @else
                            <span class="text-muted">Menunggu pemeriksaan</span>
                        @endcan
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="6"><x-empty text="Tidak ada transaksi yang perlu diperiksa." /></td></tr>
        @endforelse
    </tbody>
</x-table>
<div class="mt-3">{{ $conflicts->links() }}</div>
</div>
<p class="small text-muted mt-2">Menandai konflik tidak membuat setoran atau pembayaran. Bila uang memang diterima, catat lewat jalur yang ada (laporan petugas dari penugasan yang benar, atau pembayaran oleh admin) lalu tulis catatannya di sini.</p>

@endsection
