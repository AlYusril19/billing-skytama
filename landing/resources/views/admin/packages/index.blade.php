@extends('layouts.app')

@section('title', 'Tampilan Paket')

@section('content')

<x-page-header title="Tampilan Paket" subtitle="Nama, kecepatan & harga dibaca langsung dari Billing (Master Data → Paket Layanan). Di sini hanya info pemasaran & status tampil di website.">
    <x-slot:actions>
        <a href="{{ route('landing.admin.index') }}" class="btn btn-outline-secondary"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Landing Page</a>
    </x-slot:actions>
</x-page-header>

<div class="alert alert-info small" role="note">
    <strong>Status di landing page terpisah dari Billing.</strong>
    <span class="d-block">Aktif = tampil di katalog & bisa dipilih di form daftar. Arsip = tidak ditawarkan ke calon pelanggan baru; pelanggan lama tetap berjalan normal di Billing.
    Promo diatur di menu Promo. Paket yang nonaktif di Billing otomatis tidak tampil.</span>
</div>

<x-table>
    <caption class="visually-hidden">Paket internet Billing dan status tampilnya di landing page</caption>
    <thead>
        <tr>
            <th scope="col">Paket (Billing)</th>
            <th scope="col">Kecepatan</th>
            <th scope="col" class="text-end">Harga / bulan</th>
            <th scope="col">Status Billing</th>
            <th scope="col">Status Landing</th>
            <th scope="col">Promo</th>
            <th scope="col">Info pemasaran</th>
            @can('landing.packages')<th scope="col" class="text-end">Aksi</th>@endcan
        </tr>
    </thead>
    <tbody>
        @forelse($packages as $package)
            @php
                $display = $displays->get($package->id);
                $billingActive = $package->is_active && $package->catalog?->is_active;
                $status = $display->status ?? \Landing\Models\PackageDisplay::STATUS_HIDDEN;
                $offeredRow = $offered->get($package->id);
            @endphp
            <tr>
                <td>
                    <span class="fw-semibold">{{ $package->name }}</span>
                    <small class="text-muted d-block">{{ $package->package_code }} · {{ $package->catalog?->name }}</small>
                </td>
                <td class="small text-nowrap">{{ $package->download_speed ?: '-' }}{{ $package->upload_speed ? ' / '.$package->upload_speed : '' }}</td>
                <td class="text-end text-nowrap">Rp{{ number_format((float) $package->monthly_price, 0, ',', '.') }}</td>
                <td><span class="badge bg-label-{{ $billingActive ? 'success' : 'secondary' }}">{{ $billingActive ? 'Aktif' : 'Nonaktif' }}</span></td>
                <td>
                    <span class="badge bg-label-{{ ['active' => 'success', 'archived' => 'dark', 'hidden' => 'secondary'][$status] }}">{{ \Landing\Models\PackageDisplay::STATUSES[$status] }}</span>
                    @if($status === 'active' && ! $billingActive)
                        <small class="text-warning d-block">Tidak tampil (nonaktif di Billing)</small>
                    @endif
                </td>
                <td class="small">
                    @if($offeredRow && $offeredRow['promo'])
                        <span class="badge bg-label-warning">{{ $offeredRow['promo']['title'] }}</span>
                    @else
                        -
                    @endif
                </td>
                <td class="small text-muted" style="max-width: 260px;">
                    {{ $display?->tagline ?: '' }}
                    @if($display && $display->highlights)<span class="d-block">{{ implode(' · ', array_slice($display->highlights, 0, 4)) }}</span>@endif
                    @unless($display) Belum diatur @endunless
                </td>
                @can('landing.packages')
                    <td class="text-end">
                        <x-button.icon :href="route('landing.admin.packages.edit', $package)" icon="bx-edit" label="Atur tampilan {{ $package->name }}" variant="warning" />
                    </td>
                @endcan
            </tr>
        @empty
            <tr><td colspan="8"><x-empty text="Belum ada paket di Billing." /></td></tr>
        @endforelse
    </tbody>
</x-table>

@endsection
