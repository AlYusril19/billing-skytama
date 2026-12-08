@extends('layouts.app')

@section('title', $customer->name)

@php($rupiah = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.'))

@section('content')

<x-page-header :title="$customer->displayName()" subtitle="{{ $customer->customer_code }}{{ $customer->company ? ' · '.$customer->company : '' }}">
    <x-slot:actions>
        <x-button.back-to-customers />
        @can('customers.update')
        <a href="{{ route('customers.edit', $customer) }}" class="btn btn-warning">
            <i class="bx bx-edit me-1" aria-hidden="true"></i>Edit
        </a>
        @endcan
    </x-slot:actions>
</x-page-header>

{{-- Ringkasan tagihan --}}
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-3">
        <div class="card h-100"><div class="card-body">
            <p class="text-muted small mb-1">Status</p>
            <x-status-badge type="customer" :status="$customer->status" class="fs-6" />
        </div></div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card h-100"><div class="card-body">
            <p class="text-muted small mb-1">Layanan aktif</p>
            <p class="h5 mb-0">{{ $customer->services->where('status', 'active')->count() }} <span class="text-muted small fw-normal">dari {{ $customer->services->count() }}</span></p>
        </div></div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card h-100"><div class="card-body">
            <p class="text-muted small mb-1">Sisa tagihan ({{ $unpaidCount }} billing)</p>
            <p class="h5 mb-0 {{ $outstanding > 0 ? 'text-warning' : '' }}">{{ $rupiah($outstanding) }}</p>
        </div></div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card h-100"><div class="card-body">
            <p class="text-muted small mb-1">Lewat jatuh tempo</p>
            <p class="h5 mb-0 {{ $overdue > 0 ? 'text-danger' : '' }}">{{ $rupiah($overdue) }}</p>
        </div></div>
    </div>
</div>

<div class="row g-4">

    {{-- Data customer --}}
    <div class="col-lg-5">
        <x-card title="Data Customer">
            <dl class="row mb-0 small">
                <dt class="col-5 text-muted fw-normal">No. HP</dt>
                <dd class="col-7"><a href="tel:{{ $customer->phone }}">{{ $customer->phone }}</a></dd>

                <dt class="col-5 text-muted fw-normal">Email</dt>
                <dd class="col-7">{{ $customer->email ?: '-' }}</dd>

                <dt class="col-5 text-muted fw-normal">PIC</dt>
                <dd class="col-7">{{ $customer->pic ?: '-' }}</dd>

                <dt class="col-5 text-muted fw-normal">NIK</dt>
                <dd class="col-7">{{ $customer->nik ?: '-' }}</dd>

                <dt class="col-5 text-muted fw-normal">NPWP</dt>
                <dd class="col-7">{{ $customer->npwp ?: '-' }}</dd>

                <dt class="col-5 text-muted fw-normal">Alamat</dt>
                <dd class="col-7">{{ $customer->address }}@if($customer->village)<br><span class="text-muted">Desa {{ $customer->village }}</span>@endif</dd>

                <dt class="col-5 text-muted fw-normal">Lokasi pasang</dt>
                <dd class="col-7">
                    {{ $customer->installation_location ?: '-' }}
                    @if($customer->google_maps_url)
                        <br><a href="{{ $customer->google_maps_url }}" target="_blank" rel="noopener">Buka di Google Maps<span class="visually-hidden"> (tab baru)</span></a>
                    @elseif($customer->latitude && $customer->longitude)
                        <br><a href="https://maps.google.com/?q={{ $customer->latitude }},{{ $customer->longitude }}" target="_blank" rel="noopener">{{ $customer->latitude }}, {{ $customer->longitude }}<span class="visually-hidden"> (tab baru)</span></a>
                    @endif
                </dd>

                <dt class="col-5 text-muted fw-normal">Tgl. pasang</dt>
                <dd class="col-7">{{ $customer->installation_date?->translatedFormat('d M Y') ?? '-' }}</dd>

                <dt class="col-5 text-muted fw-normal">Catatan</dt>
                <dd class="col-7">{{ $customer->notes ?: '-' }}</dd>

                <dt class="col-5 text-muted fw-normal">Dibuat</dt>
                <dd class="col-7 mb-0">{{ $customer->created_at?->format('d/m/Y H:i') }}@if($customer->creator) oleh {{ $customer->creator->name }}@endif</dd>
            </dl>
        </x-card>

        @can('portal.view')
            @include('portal-admin._customer-card', ['customer' => $customer])
        @endcan
    </div>

    <div class="col-lg-7">

        {{-- Layanan --}}
        <x-card class="mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h2 class="h5 mb-0">Layanan</h2>
                <div class="d-flex gap-2">
                    @can('services.view')
                    <a href="{{ route('customers.services.index', $customer) }}" class="btn btn-sm btn-outline-primary">Kelola</a>
                    @endcan
                    {{-- Aturan ISP: satu customer satu layanan. --}}
                    @if($customer->services->isEmpty())
                    @can('services.create')
                    <a href="{{ route('customers.services.create', $customer) }}" class="btn btn-sm btn-primary">
                        <i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah
                    </a>
                    @endcan
                    @endif
                </div>
            </div>

            @forelse($customer->services as $service)
                <div class="d-flex justify-content-between align-items-start border-bottom py-2">
                    <div>
                        <span class="fw-semibold">{{ $service->package?->name ?? '-' }}</span>
                        <small class="text-muted d-block">
                            @if($service->isMitra())
                                {{ $service->service_number }} · <span class="badge bg-label-info">Mitra Reseller</span>
                                @if($service->bandwidthLabel()) {{ $service->bandwidthLabel() }} @endif
                                · invoice dihitung per bulan dari penjualan mitra
                                @can('mitras.view') · <a href="{{ route('mitras.show', $service) }}">kelola di menu Mitra</a>@endcan
                            @else
                                {{ $service->service_number }} · {{ $rupiah($service->monthly_price) }}/bulan · {{ $service->billingTermLabel() }}
                                @if($service->billing_day) · tagih tgl {{ $service->billing_day }}@endif
                                @if($service->isDedicated())
                                    · <span class="badge bg-label-warning">Dedicated</span>
                                    @if($service->bandwidthLabel()) {{ $service->bandwidthLabel() }} @endif
                                @endif
                            @endif
                        </small>
                        @include('customer-services._status-history', ['service' => $service, 'entries' => $statusHistory[$service->id] ?? []])
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <x-status-badge type="service" :status="$service->status" />
                        @if($service->isNetworkMapped())
                            <x-status-badge type="network" :status="$service->connection->networkState()"
                                            title="PPPoE {{ $service->connection->pppoe_username }}" />
                        @endif
                        @unless($service->isMitra())
                        @can('services.change-package')
                        @if($service->status === 'active')
                        <x-button.icon :href="route('customers.services.change-package', [$customer, $service])" icon="bx-transfer-alt" label="Ubah paket {{ $service->service_number }}" variant="primary" />
                        @endif
                        @endcan
                        @can('services.update')
                        <x-button.icon :href="route('customers.services.edit', [$customer, $service])" icon="bx-edit" label="Edit layanan {{ $service->service_number }}" variant="warning" />
                        @endcan
                        @endunless
                    </div>
                </div>
            @empty
                <p class="text-muted mb-0">Customer ini belum punya layanan.</p>
            @endforelse
        </x-card>

        {{-- Billing terakhir --}}
        <x-card>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h2 class="h5 mb-0">Tagihan Terakhir</h2>
                <div class="d-flex gap-2">
                    <a href="{{ route('customers.outstanding', $customer) }}" class="btn btn-sm btn-outline-warning">Belum Lunas</a>
                    <a href="{{ route('customers.billing-history', $customer) }}" class="btn btn-sm btn-outline-primary">Semua Riwayat</a>
                    @can('deposits.view')
                    <a href="{{ route('customers.deposits', $customer) }}" class="btn btn-sm btn-outline-success">Saldo & Deposit</a>
                    @endcan
                    @can('compensations.view')
                    <a href="{{ route('compensations.index', ['customer_id' => $customer->id]) }}" class="btn btn-sm btn-outline-info">Kompensasi</a>
                    @endcan
                </div>
            </div>

            @if($recentBillings->isEmpty())
                <p class="text-muted mb-0">Belum ada tagihan.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <caption class="visually-hidden">Enam tagihan terakhir</caption>
                        <thead>
                            <tr>
                                <th scope="col">Invoice</th>
                                <th scope="col">Jatuh Tempo</th>
                                <th scope="col" class="text-end">Sisa</th>
                                <th scope="col">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($recentBillings as $billing)
                                <tr>
                                    <td><a href="{{ route('billings.show', $billing) }}">{{ $billing->invoice_number }}</a></td>
                                    <td>{{ $billing->due_date->format('d/m/Y') }}</td>
                                    <td class="text-end">{{ $rupiah($billing->outstandingAmount()) }}</td>
                                    <td><x-status-badge type="billing" :status="$billing->status" :overdue="$billing->isOverdue()" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>
    </div>
</div>

@endsection
