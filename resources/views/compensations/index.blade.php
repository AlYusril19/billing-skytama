@extends('layouts.app')

@section('title', 'Kompensasi')

@section('content')

<x-page-header title="Kompensasi Pelanggan" subtitle="Potongan tagihan karena gangguan layanan atau kebijakan diskon. Hanya yang disetujui yang memotong tagihan.">
    <x-slot:actions>
        @can('compensations.create')
        <a href="{{ route('compensations.create') }}" class="btn btn-primary">
            <i class="bx bx-plus me-1" aria-hidden="true"></i>Ajukan Kompensasi
        </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><x-stat label="Total Kompensasi" :value="$summary['amount']" money icon="bx-gift" color="primary" hint="{{ $summary['count'] }} kompensasi (tanpa yang dibatalkan)" /></div>
    <div class="col-sm-6 col-xl-3"><x-stat label="Sudah Memotong Tagihan" :value="$summary['applied']" money icon="bx-check-circle" color="success" /></div>
    <div class="col-sm-6 col-xl-3"><x-stat label="Menunggu Persetujuan" :value="$summary['by_status']['pending']['amount'] ?? 0" money icon="bx-time" color="warning" hint="{{ $summary['by_status']['pending']['count'] ?? 0 }} pengajuan" /></div>
    <div class="col-sm-6 col-xl-3"><x-stat label="Belum Terpakai" :value="round($summary['amount'] - $summary['applied'] - ($summary['by_status']['pending']['amount'] ?? 0), 2)" money icon="bx-hourglass" color="info" hint="Disetujui, menunggu tagihan berikutnya" /></div>
</div>

<x-filter :action="route('compensations.index')">
    <x-form.search label="Cari" placeholder="No. kompensasi, nama, no. layanan" col="col-md-4" />
    <div class="col-md-2">
        <label for="filter-status" class="form-label">Status</label>
        <select id="filter-status" name="status" class="form-select">
            <option value="">Semua</option>
            @foreach(\App\Models\CustomerCompensation::STATUSES as $value => $label)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2">
        <label for="filter-method" class="form-label">Metode</label>
        <select id="filter-method" name="method" class="form-select">
            <option value="">Semua</option>
            @foreach(\App\Models\CustomerCompensation::METHODS as $value => $label)
                <option value="{{ $value }}" @selected(request('method') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2">
        <label for="filter-period" class="form-label">Periode</label>
        <select id="filter-period" name="billing_period_id" class="form-select">
            <option value="">Semua</option>
            @foreach($periods as $period)
                <option value="{{ $period->id }}" @selected((string) request('billing_period_id') === (string) $period->id)>{{ $period->code }}</option>
            @endforeach
        </select>
    </div>
</x-filter>

<x-table>
    <caption class="visually-hidden">Daftar kompensasi</caption>
    <thead>
        <tr>
            <th scope="col">No.</th>
            <th scope="col">Pelanggan / Layanan</th>
            <th scope="col">Metode</th>
            <th scope="col">Periode</th>
            <th scope="col">Status</th>
            <th scope="col" class="text-end">Nominal</th>
        </tr>
    </thead>
    <tbody>
        @forelse($compensations as $compensation)
            <tr>
                <td>
                    <a href="{{ route('compensations.show', $compensation) }}" class="fw-semibold">{{ $compensation->compensation_number }}</a>
                    <small class="text-muted d-block">{{ $compensation->created_at->format('d/m/Y') }} · {{ $compensation->creator?->name }}</small>
                </td>
                <td>
                    <x-customer-name :customer="$compensation->customer" />
                    <small class="text-muted d-block">{{ $compensation->service?->service_number }}</small>
                </td>
                <td>
                    {{ $compensation->methodLabel() }}
                    <small class="text-muted d-block">
                        {{ $compensation->method === 'downtime' ? $compensation->downtimeLabel() : rtrim(rtrim((string) $compensation->percentage, '0'), '.').'%' }}
                    </small>
                </td>
                <td>{{ $compensation->period?->code }}</td>
                <td><span class="badge bg-label-{{ ['pending' => 'warning', 'approved' => 'info', 'applied' => 'success', 'cancelled' => 'secondary'][$compensation->status] ?? 'secondary' }}">{{ $compensation->statusLabel() }}</span></td>
                <td class="text-end text-nowrap">@rupiah($compensation->amount)</td>
            </tr>
        @empty
            <tr><td colspan="6"><x-empty text="Belum ada kompensasi." /></td></tr>
        @endforelse
    </tbody>
</x-table>

<div class="mt-3">{{ $compensations->links() }}</div>

@endsection
