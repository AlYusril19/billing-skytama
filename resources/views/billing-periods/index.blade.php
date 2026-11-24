@extends('layouts.app')

@section('title', 'Periode Billing')

@section('content')

<x-page-header title="Periode Billing" subtitle="Buat periode bulanan lalu generate tagihan untuk layanan aktif">
    <x-slot:actions>
        @can('configurations.manage')
        <a href="{{ route('configurations.index') }}" class="btn btn-outline-secondary">
            <i class="bx bx-cog me-1" aria-hidden="true"></i>Atur Otomatis
        </a>
        @endcan
        @can('billing-periods.manage')
        <a href="{{ route('billing-periods.create') }}" class="btn btn-primary">
            <i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah Periode
        </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="alert alert-info small" role="note">
    Mode penagihan: <strong>{{ $billingMode === 'per_service' ? 'per layanan (jatuh tempo mengikuti tanggal tagih tiap layanan)' : 'global (jatuh tempo = tanggal penagihan periode)' }}</strong>.
    Generate bisa diulang kapan saja: hanya layanan aktif yang belum punya tagihan di periode tersebut yang akan ditagih.
</div>

<x-table>
    <caption class="visually-hidden">Daftar periode billing</caption>
    <thead>
        <tr>
            <th scope="col">Periode</th>
            <th scope="col">Tanggal Penagihan</th>
            <th scope="col" class="text-end">Jumlah Billing</th>
            <th scope="col">Status</th>
            <th scope="col" class="text-end">Aksi</th>
        </tr>
    </thead>
    <tbody>
        @forelse($periods as $period)
            <tr>
                <td>
                    <span class="fw-semibold">{{ \Carbon\Carbon::create($period->year, $period->month, 1)->translatedFormat('F Y') }}</span>
                    <small class="text-muted d-block">{{ $period->code }}</small>
                </td>
                <td>{{ $period->billing_date->format('d/m/Y') }}</td>
                <td class="text-end">
                    @if($period->billings_count > 0)
                        <a href="{{ route('billings.index', ['billing_period_id' => $period->id]) }}">{{ $period->billings_count }}</a>
                    @else
                        0
                    @endif
                </td>
                <td>
                    @php([$label, $color] = match ($period->status) {
                        'generated' => ['Sudah digenerate', 'success'],
                        'closed' => ['Ditutup', 'dark'],
                        default => ['Draft', 'secondary'],
                    })
                    <span class="badge bg-label-{{ $color }}">{{ $label }}</span>
                    @if($period->generated_at)
                        <small class="text-muted d-block">{{ $period->generated_at->format('d/m/Y H:i') }}</small>
                    @endif
                </td>
                <td class="text-end">
                    @if($period->status !== 'closed')
                        @can('billing-periods.manage')
                        <form action="{{ route('billing-periods.generate', $period) }}" method="POST" class="d-inline"
                              onsubmit="this.querySelector('button').disabled = true;">
                            @csrf
                            <button type="submit" class="btn btn-sm {{ $period->status === 'draft' ? 'btn-primary' : 'btn-outline-primary' }}">
                                <i class="bx bx-refresh me-1" aria-hidden="true"></i>
                                {{ $period->status === 'draft' ? 'Generate' : 'Generate layanan baru' }}
                            </button>
                        </form>
                        @endcan
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="5">
                    <x-empty text="Belum ada periode billing." />
                </td>
            </tr>
        @endforelse
    </tbody>
</x-table>

<div class="mt-3">
    {{ $periods->links() }}
</div>

@endsection
