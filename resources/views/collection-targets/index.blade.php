@extends('layouts.app')

@section('title', 'Target Penagihan')

@section('content')

<x-page-header title="Target Penagihan" subtitle="Target = total tagihan layanan di periode ini. Pencapaian = tagihan yang lunas di bulan ini (termasuk pelunasan tunggakan) + deposit diterima. Bisa melebihi 100%." />

<x-filter :action="route('collection-targets.index')">
    <div class="col-md-3">
        <label for="filter-period" class="form-label">Periode</label>
        <select id="filter-period" name="billing_period_id" class="form-select">
            @foreach($periods as $option)
                <option value="{{ $option->id }}" @selected($period?->id === $option->id)>{{ $option->code }}</option>
            @endforeach
        </select>
    </div>
</x-filter>

@if(! $report)
    <x-empty text="Belum ada periode billing." />
@else
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3"><x-stat label="Target Penagihan" :value="$report['target_base']" money icon="bx-receipt" color="primary" hint="{{ $report['service_count'] }} layanan ditagih" /></div>
        <div class="col-sm-6 col-xl-3"><x-stat label="Pencapaian" :value="$report['collected']" money icon="bx-check-circle" color="success" hint="Lunas & deposit {{ \Carbon\Carbon::parse($report['month_start'])->format('d/m') }}–{{ \Carbon\Carbon::parse($report['month_end'])->format('d/m/Y') }}" /></div>
        <div class="col-sm-6 col-xl-3"><x-stat label="Kurang dari Target" :value="$report['outstanding']" money icon="bx-wallet" color="warning" /></div>
        <div class="col-sm-6 col-xl-3">
            <div class="card h-100"><div class="card-body">
                <p class="text-muted small mb-1">Persentase pencapaian</p>
                <p class="h3 mb-0">{{ $report['percentage'] === null ? '-' : number_format($report['percentage'], 2, ',', '.').'%' }}</p>
            </div></div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        @foreach(['target_1' => 'Target 1', 'target_2' => 'Target 2'] as $key => $label)
            @php($level = $report[$key])
            <div class="col-md-6">
                <x-card>
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <h2 class="h5 mb-0">{{ $label }} · {{ rtrim(rtrim(number_format($level['percentage'], 2, '.', ''), '0'), '.') }}%</h2>
                        <span class="badge {{ $level['achieved'] ? 'bg-success' : 'bg-label-danger' }}">{{ $level['achieved'] ? 'Tercapai' : 'Belum tercapai' }}</span>
                    </div>
                    @php($progress = $level['required_amount'] > 0 ? min(100, $report['collected'] / $level['required_amount'] * 100) : 100)
                    <div class="progress mb-2" role="progressbar" aria-label="Progres {{ $label }}" aria-valuenow="{{ (int) $progress }}" aria-valuemin="0" aria-valuemax="100">
                        <div class="progress-bar {{ $level['achieved'] ? 'bg-success' : '' }}" style="width: {{ $progress }}%"></div>
                    </div>
                    <dl class="row small mb-0">
                        <dt class="col-6 text-muted fw-normal">Nominal target</dt>
                        <dd class="col-6 text-end">@rupiah($level['required_amount'])</dd>
                        <dt class="col-6 text-muted fw-normal">Kekurangan</dt>
                        <dd class="col-6 text-end fw-semibold {{ $level['shortfall'] > 0 ? 'text-danger' : 'text-success' }}">@rupiah($level['shortfall'])</dd>
                    </dl>
                </x-card>
            </div>
        @endforeach
    </div>

    <div class="row g-4">
        <div class="col-lg-6">
            <x-card title="Rincian {{ $report['period']['code'] }}">
                <table class="table table-sm mb-0">
                    <caption class="visually-hidden">Rincian perhitungan target</caption>
                    <tbody>
                        <tr class="table-light"><th scope="row" colspan="2">Target</th></tr>
                        <tr><th scope="row" class="fw-normal">Tagihan {{ $report['service_count'] }} layanan (setelah prorata & kompensasi)</th><td class="text-end">@rupiah($report['total_amount'])</td></tr>
                        <tr><th scope="row" class="fw-normal">− Sudah dibayar dari deposit ({{ $report['deposit_billing_count'] }} tagihan)</th><td class="text-end">@rupiah($report['deposit_paid'])</td></tr>
                        <tr class="fw-semibold"><th scope="row">Target penagihan</th><td class="text-end">@rupiah($report['target_base'])</td></tr>
                        <tr class="table-light"><th scope="row" colspan="2">Pencapaian {{ \Carbon\Carbon::parse($report['month_start'])->format('d/m') }}–{{ \Carbon\Carbon::parse($report['month_end'])->format('d/m/Y') }}</th></tr>
                        <tr><th scope="row" class="fw-normal">Tagihan periode ini yang lunas ({{ $report['settled_current_count'] }})</th><td class="text-end">@rupiah($report['settled_current'])</td></tr>
                        <tr><th scope="row" class="fw-normal">+ Pelunasan tunggakan periode lain ({{ $report['settled_arrears_count'] }})</th><td class="text-end">@rupiah($report['settled_arrears'])</td></tr>
                        <tr><th scope="row" class="fw-normal">+ Deposit diterima ({{ $report['deposits_received_count'] }})</th><td class="text-end">@rupiah($report['deposits_received'])</td></tr>
                        <tr><th scope="row" class="fw-normal">− Refund deposit</th><td class="text-end">@rupiah($report['refunds'])</td></tr>
                        <tr class="fw-semibold"><th scope="row">Pencapaian</th><td class="text-end">@rupiah($report['collected'])</td></tr>
                    </tbody>
                </table>
                <p class="small text-muted mt-2 mb-0">
                    Target {{ $report['targets_source'] === 'period' ? 'tersimpan untuk periode ini' : 'mengikuti nilai global (periode belum digenerate)' }}.
                    Tagihan dihitung di bulan pelunasannya; yang baru dibayar sebagian belum dihitung.
                </p>
            </x-card>
        </div>

        @can('collection-target.manage')
        <div class="col-lg-6">
            <x-card title="Atur Target {{ $report['period']['code'] }}" class="mb-4">
                <form action="{{ route('collection-targets.period', $period) }}" method="POST" class="row g-2 align-items-end" novalidate>
                    @csrf @method('PUT')
                    <div class="col-5"><x-form.input type="number" name="target_1" label="Target 1 (%)" step="0.01" min="0.01" max="100" :value="$report['target_1']['percentage']" required /></div>
                    <div class="col-5"><x-form.input type="number" name="target_2" label="Target 2 (%)" step="0.01" min="0.01" max="100" :value="$report['target_2']['percentage']" required /></div>
                    <div class="col-2 mb-3"><button type="submit" class="btn btn-primary w-100">Simpan</button></div>
                </form>
            </x-card>
            <x-card title="Target Global" subtitle="Dipakai untuk periode yang digenerate berikutnya.">
                <form action="{{ route('collection-targets.defaults') }}" method="POST" class="row g-2 align-items-end" novalidate>
                    @csrf @method('PUT')
                    <div class="col-5"><x-form.input type="number" name="target_1" id="default_target_1" label="Target 1 (%)" step="0.01" min="0.01" max="100" :value="$defaults['target_1']" required /></div>
                    <div class="col-5"><x-form.input type="number" name="target_2" id="default_target_2" label="Target 2 (%)" step="0.01" min="0.01" max="100" :value="$defaults['target_2']" required /></div>
                    <div class="col-2 mb-3"><button type="submit" class="btn btn-outline-primary w-100">Simpan</button></div>
                </form>
            </x-card>
        </div>
        @endcan
    </div>
@endif

@endsection
