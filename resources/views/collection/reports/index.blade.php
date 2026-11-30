@extends('layouts.app')

@section('title', 'Laporan Penagihan Kolektif')

@section('content')

<x-page-header title="Laporan & Target Kolektif" subtitle="Pencapaian = setoran petugas yang disahkan ÷ nominal tagihan yang menjadi tanggung jawabnya.">
    <x-slot:actions>
        @can('collection-target.view')<a href="{{ route('collection-targets.index') }}" class="btn btn-outline-secondary">Target Perusahaan</a>@endcan
    </x-slot:actions>
</x-page-header>

@if(! $report)
    <div class="card"><x-empty text="Belum ada periode billing." /></div>
@else

<form method="GET" class="mb-3 d-flex gap-2 align-items-end flex-wrap" data-live-filter>
    <div>
        <label for="periode" class="form-label small">Periode</label>
        <select id="periode" name="periode" class="form-select js-select2">
            @foreach($periods as $p)<option value="{{ $p->id }}" @selected($p->id === $period->id)>{{ $p->code }}</option>@endforeach
        </select>
    </div>
</form>

@php($o = $report['overall'])
<div class="row g-3 mb-3">
    <div class="col-lg-4">
        <x-card title="Seluruh tim kolektif">
            @include('collection.partials.target-bar', ['totals' => $o])
        </x-card>
    </div>
    <div class="col-lg-8">
        <div class="row g-3">
            <div class="col-6 col-md-4"><x-stat label="Tanggung jawab" :value="$o['responsibility']" money icon="bx-receipt" color="info" /></div>
            <div class="col-6 col-md-4"><x-stat label="Terkumpul (disahkan)" :value="$o['collected']" money icon="bx-money" color="success" /></div>
            <div class="col-6 col-md-4"><x-stat label="Outstanding belum tertagih" :value="$o['outstanding']" money icon="bx-wallet" color="warning" /></div>
            <div class="col-6 col-md-4"><x-stat label="Setoran pending" :value="$o['pending']" money icon="bx-time" /></div>
            <div class="col-6 col-md-4"><x-stat label="Dibayar lewat jalur lain" :value="$o['other_channels']" money icon="bx-transfer" hint="Transfer/online/deposit, bukan hasil petugas" /></div>
            <div class="col-6 col-md-4"><x-stat label="Belum ada petugas" :value="$report['unassigned_customers']" icon="bx-user-x" color="danger" :hint="'Outstanding Rp'.number_format($report['unassigned_outstanding'], 0, ',', '.')" /></div>
        </div>
    </div>
</div>

<h2 class="h5">Per petugas</h2>
<x-table>
    <thead><tr><th>Petugas</th><th>Tim</th><th class="text-end">Pelanggan aktif</th><th class="text-end">Tanggung jawab</th><th class="text-end">Terkumpul</th><th class="text-end">Outstanding</th><th style="min-width:220px">Target</th><th></th></tr></thead>
    <tbody>
        @forelse($report['collectors'] as $row)
            <tr>
                <td class="fw-semibold">{{ $row['name'] }}</td>
                <td class="small">{{ $row['team'] ?? '-' }}</td>
                <td class="text-end">{{ $row['customers'] }}</td>
                <td class="text-end text-nowrap">@rupiah($row['responsibility'])</td>
                <td class="text-end text-nowrap">@rupiah($row['collected'])</td>
                <td class="text-end text-nowrap">@rupiah($row['outstanding'])</td>
                <td>@include('collection.partials.target-bar', ['totals' => $row])</td>
                <td><a href="{{ route('collection.reports.index', ['periode' => $period->id, 'petugas' => $row['user_id']]) }}" class="small">Riwayat</a></td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-muted small">Belum ada penugasan pada periode ini.</td></tr>
        @endforelse
    </tbody>
</x-table>

@if($report['teams']->isNotEmpty())
    <h2 class="h5 mt-4">Per tim</h2>
    <x-table>
        <thead><tr><th>Tim</th><th class="text-end">Pelanggan</th><th class="text-end">Tanggung jawab</th><th class="text-end">Terkumpul</th><th class="text-end">Outstanding</th><th style="min-width:220px">Target</th></tr></thead>
        <tbody>
            @foreach($report['teams'] as $row)
                <tr>
                    <td class="fw-semibold">{{ $row['name'] }}</td>
                    <td class="text-end">{{ $row['assignments'] }}</td>
                    <td class="text-end text-nowrap">@rupiah($row['responsibility'])</td>
                    <td class="text-end text-nowrap">@rupiah($row['collected'])</td>
                    <td class="text-end text-nowrap">@rupiah($row['outstanding'])</td>
                    <td>@include('collection.partials.target-bar', ['totals' => $row])</td>
                </tr>
            @endforeach
        </tbody>
    </x-table>
@endif

<h2 class="h5 mt-4">Per desa</h2>
<x-table>
    <thead><tr><th>Desa</th><th>Petugas aktif</th><th class="text-end">Pelanggan</th><th class="text-end">Tanggung jawab</th><th class="text-end">Terkumpul</th><th class="text-end">Outstanding</th><th class="text-end">%</th></tr></thead>
    <tbody>
        @foreach($report['villages'] as $row)
            <tr>
                <td class="fw-semibold">{{ $row['name'] }}</td>
                <td class="small">{{ implode(', ', $row['collectors']) ?: '-' }}</td>
                <td class="text-end">{{ $row['assignments'] }}</td>
                <td class="text-end text-nowrap">@rupiah($row['responsibility'])</td>
                <td class="text-end text-nowrap">@rupiah($row['collected'])</td>
                <td class="text-end text-nowrap">@rupiah($row['outstanding'])</td>
                <td class="text-end">{{ $row['percentage'] === null ? '-' : number_format($row['percentage'], 1, ',', '.').'%' }}</td>
            </tr>
        @endforeach
    </tbody>
</x-table>

@if($historyUser)
    <h2 class="h5 mt-4">Riwayat pencapaian: {{ \App\Models\User::find($historyUser)?->name }}</h2>
    <x-table>
        <thead><tr><th>Periode</th><th class="text-end">Tanggung jawab</th><th class="text-end">Terkumpul</th><th class="text-end">%</th><th>Target 1</th><th>Target 2</th></tr></thead>
        <tbody>
            @foreach($history as $h)
                <tr>
                    <td>{{ $h['period']->code }}</td>
                    <td class="text-end">@rupiah($h['responsibility'])</td>
                    <td class="text-end">@rupiah($h['collected'])</td>
                    <td class="text-end">{{ $h['percentage'] === null ? '-' : number_format($h['percentage'], 1, ',', '.').'%' }}</td>
                    <td>{{ $h['target']['target_1']['achieved'] ? 'Tercapai' : 'Belum' }}</td>
                    <td>{{ $h['target']['target_2']['achieved'] ? 'Tercapai' : 'Belum' }}</td>
                </tr>
            @endforeach
        </tbody>
    </x-table>
@endif

<h2 class="h5 mt-4">Target khusus periode {{ $period->code }}</h2>
<p class="small text-muted">Tanpa target khusus, petugas & tim memakai target umum perusahaan periode ini
    (Target 1 {{ $companyTarget['target_1'] }}% · Target 2 {{ $companyTarget['target_2'] }}%). Mengatur target di sini tidak mengubah target perusahaan.</p>
<div class="row g-3">
    <div class="col-lg-6">
        <x-table>
            <thead><tr><th>Untuk</th><th>Target 1</th><th>Target 2</th>@can('collection.target-manage')<th></th>@endcan</tr></thead>
            <tbody>
                @forelse($customTargets as $t)
                    <tr>
                        <td>{{ $t->user?->name ?? ('Tim '.$t->team?->name) }}</td>
                        <td>{{ (float) $t->target_1 }}%</td>
                        <td>{{ (float) $t->target_2 }}%</td>
                        @can('collection.target-manage')
                            <td class="text-end">
                                <form action="{{ route('collection.targets.reset', $t) }}" method="POST" onsubmit="return confirm('Hapus target khusus ini?')">@csrf @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger">Hapus</button>
                                </form>
                            </td>
                        @endcan
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-muted small">Belum ada target khusus.</td></tr>
                @endforelse
            </tbody>
        </x-table>
    </div>
    @can('collection.target-manage')
        <div class="col-lg-6">
            <form action="{{ route('collection.targets.update', $period) }}" method="POST" class="card">
                @csrf @method('PUT')
                <div class="card-body row g-2">
                    <div class="col-md-4">
                        <x-form.select class="js-select2" name="scope" label="Berlaku untuk" :options="['collector' => 'Petugas', 'team' => 'Tim']" :placeholder="null" required />
                    </div>
                    <div class="col-md-8">
                        <x-form.select class="js-select2" name="user_id" label="Petugas" :options="$collectors->pluck('name', 'id')->all()" />
                        <x-form.select class="js-select2" name="team_id" label="Tim" :options="$teams->pluck('name', 'id')->all()" />
                    </div>
                    <div class="col-6"><x-form.input type="number" name="target_1" label="Target 1 (%)" required step="0.01" min="1" max="100" :value="$companyTarget['target_1']" /></div>
                    <div class="col-6"><x-form.input type="number" name="target_2" label="Target 2 (%)" required step="0.01" min="1" max="100" :value="$companyTarget['target_2']" /></div>
                    <div class="col-12"><button class="btn btn-primary">Simpan Target Khusus</button></div>
                </div>
            </form>
        </div>
    @endcan
</div>
@endif

@include('collection.partials.select2')

@endsection
