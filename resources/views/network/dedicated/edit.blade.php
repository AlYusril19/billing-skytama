@extends('layouts.app')

@section('title', 'Monitoring IP Dedicated')

@section('content')

@php
    $states = \App\Services\Network\ClientMonitoringService::STATES;
    $state = $connection ? $connection->ipMonitorState() : 'not_monitored';
    $time = fn ($at) => $at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? '-';
    $back = \App\Services\Network\NetworkQueryService::mappingReturnQuery(request()->query());
@endphp

<x-page-header :title="'Monitoring IP '.$service->service_number"
               :subtitle="$service->customer->name.' · '.($service->package?->name ?? '-').($service->bandwidthLabel() ? ' · '.$service->bandwidthLabel() : '')">
    <x-slot:actions>
        <x-button.cancel :href="route('network.mappings.index', $back ?: ['search' => $service->service_number])">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<div class="row g-4">
    <div class="col-lg-7">
        <form action="{{ route('network.dedicated.update', $service) }}" method="POST" novalidate>
            @csrf
            @method('PUT')
            @foreach($back as $key => $value)
                <input type="hidden" name="back[{{ $key }}]" value="{{ $value }}">
            @endforeach

            <x-card title="IP Client" subtitle="Layanan {{ $service->isMitra() ? 'mitra' : 'dedicated' }} tidak memakai PPPoE. Server billing mengecek IP ini tiap menit; gangguannya tampil di Monitoring dengan prioritas tinggi.">
                @if($errors->any())
                    <div class="alert alert-danger" role="alert">
                        <ul class="mb-0 ps-3">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif

                <x-form.input name="ip_address" label="Alamat IP client" :value="old('ip_address', $connection?->ip_address)" autocomplete="off"
                              placeholder="mis. 103.10.20.30" help="IP yang bisa dijangkau dari server billing (publik / lewat VPN). Kosongkan untuk berhenti memantau." />

                <div class="row">
                    <div class="col-md-6">
                        <x-form.select name="monitor_method" label="Metode" :options="$methods" :placeholder="null"
                                       :selected="old('monitor_method', $connection?->monitor_method ?? 'icmp')"
                                       help="Pakai TCP connect bila ICMP (ping) diblokir di perangkat client." />
                    </div>
                    <div class="col-md-6">
                        <x-form.input type="number" name="monitor_port" label="Port (khusus TCP)" min="1" max="65535"
                                      :value="old('monitor_port', $connection?->monitor_port)" placeholder="mis. 80, 443, 8291" />
                    </div>
                </div>

                <x-form.textarea name="notes" label="Catatan">{{ old('notes', $connection?->notes) }}</x-form.textarea>

                <x-slot:footer>
                    <x-button.save>Simpan & Cek Sekarang</x-button.save>
                </x-slot:footer>
            </x-card>
        </form>
    </div>

    <div class="col-lg-5">
        <x-card title="Status Saat Ini">
            <dl class="row mb-0">
                <dt class="col-5">Status Layanan</dt>
                <dd class="col-7"><x-status-badge type="service" :status="$service->status" /></dd>
                <dt class="col-5">Status IP</dt>
                <dd class="col-7">{{ $states[$state] ?? $state }} <span class="badge bg-label-danger ms-1">Prioritas tinggi</span></dd>
                <dt class="col-5">Latensi / Loss</dt>
                <dd class="col-7">{{ $connection?->ip_online ? $connection->ip_latency_ms.' ms' : '-' }} · {{ $connection?->ip_loss_percent !== null ? $connection->ip_loss_percent.'%' : '-' }}</dd>
                <dt class="col-5">Dicek</dt>
                <dd class="col-7">{{ $time($connection?->ip_checked_at) }}</dd>
                <dt class="col-5">Terakhir merespons</dt>
                <dd class="col-7">{{ $time($connection?->ip_last_seen_at) }}</dd>
                @if($connection?->ip_down_since)
                    <dt class="col-5">Tidak merespons sejak</dt>
                    <dd class="col-7 text-danger">{{ $time($connection->ip_down_since) }}</dd>
                @endif
            </dl>
            <p class="form-text mb-0 mt-3">
                Dihitung <em>down</em> setelah tidak merespons ≥ {{ \App\Models\ServiceConnection::ipDownGraceMinutes() }} menit.
                Tidak ada notifikasi WhatsApp/Telegram per pelanggan; teknisi membaca <code>priority: high</code> dari API monitoring.
            </p>
        </x-card>
    </div>
</div>

@endsection
