@extends('layouts.app')

@section('title', 'Penugasan Penagihan')

@section('content')

<x-page-header title="Penugasan Penagihan Kolektif" subtitle="Daftar pelanggan yang ditagih per periode. Outstanding dihitung dari kewajiban aktual (pembayaran parsial & deposit teralokasi sudah dikurangi).">
    <x-slot:actions>
        <a href="{{ route('collection.villages.index') }}" class="btn btn-outline-secondary"><i class="bx bx-map-alt me-1" aria-hidden="true"></i>PIC Desa</a>
        @if($period)
            @can('collection.assign')
                <form action="{{ route('collection.assignments.generate', $period) }}" method="POST" class="d-inline">
                    @csrf
                    <button class="btn btn-primary"><i class="bx bx-list-plus me-1" aria-hidden="true"></i>Buat / Lengkapi Daftar {{ $period->code }}</button>
                </form>
            @endcan
        @endif
    </x-slot:actions>
</x-page-header>

@if(! $period)
    <div class="card"><x-empty text="Belum ada periode billing." /></div>
@else

<form method="GET" class="card mb-3" role="search" aria-label="Filter penugasan" data-live-filter>
    <div class="card-body row g-3 align-items-end">
        <div class="col-sm-6 col-md-4 col-xl-2">
            <label class="form-label small" for="periode">Periode</label>
            <select id="periode" name="periode" class="form-select js-select2">
                @foreach($periods as $p)<option value="{{ $p->id }}" @selected($p->id === $period->id)>{{ $p->code }}</option>@endforeach
            </select>
        </div>
        <div class="col-sm-6 col-md-4 col-xl-2">
            <label class="form-label small" for="petugas">Petugas</label>
            <select id="petugas" name="petugas" class="form-select js-select2" data-placeholder="Semua petugas">
                <option value=""></option>
                <option value="none" @selected($filters['collector'] === 'none')>Belum ada petugas</option>
                @foreach($collectors as $c)<option value="{{ $c->id }}" @selected($filters['collector'] === (string) $c->id)>{{ $c->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-sm-6 col-md-4 col-xl-2">
            <label class="form-label small" for="desa">Desa</label>
            <select id="desa" name="desa" class="form-select js-select2" data-placeholder="Semua desa">
                <option value=""></option>
                @foreach($villages as $v)<option value="{{ $v['key'] }}" @selected($filters['village'] === $v['key'])>{{ $v['name'] }}</option>@endforeach
            </select>
        </div>
        <div class="col-sm-6 col-md-4 col-xl-2">
            <label class="form-label small" for="status">Pembayaran</label>
            <select id="status" name="status" class="form-select js-select2" data-placeholder="Semua status">
                <option value=""></option>
                @foreach(['unpaid' => 'Belum bayar', 'partial' => 'Bayar sebagian', 'paid' => 'Lunas'] as $k => $l)<option value="{{ $k }}" @selected($filters['state'] === $k)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div class="col-sm-6 col-md-4 col-xl-2">
            <label class="form-label small" for="q">Cari</label>
            <input id="q" type="search" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="Nama / kode">
        </div>
        <div class="col-sm-6 col-md-4 col-xl-2">
            <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" role="switch" name="riwayat" value="1" id="riwayat" @checked($filters['history'])>
                <label class="form-check-label small" for="riwayat">Tampilkan riwayat</label>
            </div>
            <button type="submit" class="visually-hidden">Terapkan filter</button>
        </div>
    </div>
</form>

<div class="row g-3 mb-3">
    <div class="col-6 col-md-4"><x-stat label="Pelanggan aktif" :value="$summary['customers']" icon="bx-user" /></div>
    <div class="col-6 col-md-4"><x-stat label="Belum ada petugas" :value="$summary['unassigned']" icon="bx-user-x" color="danger" :href="route('collection.assignments.index', ['periode' => $period->id, 'petugas' => 'none'])" /></div>
    <div class="col-6 col-md-4"><x-stat label="Sudah lunas" :value="$summary['paid']" icon="bx-check" color="success" :hint="$summary['outstanding_customers'].' masih outstanding'" /></div>
    <div class="col-6 col-md-4"><x-stat label="Tanggung jawab" :value="$summary['responsibility']" money icon="bx-receipt" color="info" /></div>
    <div class="col-6 col-md-4"><x-stat label="Outstanding" :value="$summary['outstanding']" money icon="bx-wallet" color="warning" /></div>
    <div class="col-6 col-md-4"><x-stat label="Terkumpul petugas" :value="$summary['collected']" money icon="bx-money" color="success" /></div>
</div>

<form action="{{ route('collection.assignments.assign') }}" method="POST" id="assign-form">
    @csrf
    <input type="hidden" name="billing_period_id" value="{{ $period->id }}">

    @canany(['collection.assign', 'collection.reassign'])
        <div class="card mb-3">
            <div class="card-header pb-0">
                <h2 class="h6 mb-1">Penugasan darurat / pelanggan tanpa PIC</h2>
                <p class="small text-muted mb-0">
                    Pelanggan di desa ber-PIC otomatis menjadi tanggung jawab PIC. Gunakan form ini bila PIC berhalangan
                    atau pelanggan belum punya PIC: penugasan ke petugas lain <strong>hanya berlaku untuk periode {{ $period->code }}</strong>,
                    periode berikutnya kembali ke PIC desa. Memilih PIC desa itu sendiri = mengembalikan ke PIC.
                </p>
            </div>
            <div class="card-body row g-3 align-items-end pt-3">
                <div class="col-md-6 col-xl-3">
                    <label class="form-label small" for="collector_user_id">Petugas</label>
                    <select id="collector_user_id" name="collector_user_id" class="form-select js-select2" required data-placeholder="Pilih petugas">
                        <option value=""></option>
                        @foreach($collectors as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                    </select>
                </div>
                @if($candidates->isNotEmpty())
                    <div class="col-md-6 col-xl-4">
                        <label class="form-label small" for="extra">Tambah pelanggan yang belum ada di daftar ({{ $candidates->count() }})</label>
                        <select id="extra" name="customer_ids[]" class="form-select js-select2" multiple data-placeholder="Cari nama / kode pelanggan">
                            @foreach($candidates as $c)<option value="{{ $c->id }}">{{ $c->displayName() }} · {{ $c->customer_code }}{{ $c->village ? ' · '.$c->village : '' }}</option>@endforeach
                        </select>
                    </div>
                @endif
                <div class="col-md-8 col-xl-3">
                    <label class="form-label small" for="notes">Alasan / catatan</label>
                    <input id="notes" name="notes" class="form-control" maxlength="500" placeholder="mis. PIC sakit">
                </div>
                <div class="col-md-4 col-xl-2">
                    <button class="btn btn-primary w-100"><i class="bx bx-user-check me-1" aria-hidden="true"></i>Tugaskan</button>
                </div>
                <div class="col-12 small text-muted mt-1">Centang pelanggan di tabel dan/atau pilih dari daftar tambahan. Riwayat penugasan lama tetap tersimpan.</div>
            </div>
        </div>
    @endcanany

    <x-table>
        <caption class="visually-hidden">Penugasan penagihan periode {{ $period->code }}</caption>
        <thead>
            <tr>
                @canany(['collection.assign', 'collection.reassign'])
                    <th scope="col" style="width: 36px;"><input type="checkbox" class="form-check-input" aria-label="Pilih semua" onclick="document.querySelectorAll('.pick').forEach(c => c.checked = this.checked)"></th>
                @endcanany
                <th scope="col">Customer</th>
                <th scope="col">Desa</th>
                <th scope="col">Petugas</th>
                <th scope="col" class="text-end">Tanggung jawab</th>
                <th scope="col" class="text-end">Outstanding</th>
                <th scope="col" class="text-end">Terkumpul</th>
                <th scope="col">Status</th>
                <th scope="col">Ditugaskan</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                @php($a = $row['a'])
                <tr @class(['table-secondary' => ! $a->isActive()])>
                    @canany(['collection.assign', 'collection.reassign'])
                        <td>@if($a->isActive())<input type="checkbox" name="customer_ids[]" value="{{ $a->customer_id }}" class="form-check-input pick" aria-label="Pilih {{ $a->customer?->name }}">@endif</td>
                    @endcanany
                    <td>
                        <a href="{{ route('collection.assignments.show', $a) }}" class="fw-semibold"><x-customer-name :customer="$a->customer" field /></a>
                        <small class="text-muted d-block">{{ $a->customer?->customer_code }} · {{ $a->billings->pluck('service_number')->unique()->join(', ') }} · {{ $a->billings->count() }} tagihan</small>
                    </td>
                    <td class="small">{{ $a->village_name ?: '-' }}</td>
                    <td class="small">
                        {{ $a->collector?->name ?? '—' }}
                        <span class="d-block text-muted">{{ \App\Models\CollectionAssignment::SOURCES[$a->source] }}</span>
                    </td>
                    <td class="text-end text-nowrap">@rupiah($row['responsibility'])</td>
                    <td class="text-end text-nowrap">@rupiah($row['outstanding'])</td>
                    <td class="text-end text-nowrap">@rupiah($row['collected'])@if($row['pending'] > 0)<small class="d-block text-warning">+@rupiah($row['pending']) pending</small>@endif</td>
                    <td>
                        @include('collection.partials.state-badge', ['state' => $row['state']])
                        <small class="d-block text-muted">{{ $a->visitLabel() }}</small>
                    </td>
                    <td class="small text-nowrap">
                        {{ $a->assigned_at->format('d/m/Y') }}
                        @unless($a->isActive())<span class="d-block text-muted">Ditutup: {{ \App\Models\CollectionAssignment::END_REASONS[$a->end_reason] ?? $a->end_reason }}</span>@endunless
                    </td>
                </tr>
            @empty
                <tr><td colspan="9"><x-empty text="Belum ada penugasan pada periode ini. Tetapkan PIC desa atau klik tombol Buat / Lengkapi Daftar." /></td></tr>
            @endforelse
        </tbody>
    </x-table>
</form>
@endif

@include('collection.partials.select2')

@endsection
