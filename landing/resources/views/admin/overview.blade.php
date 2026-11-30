@extends('layouts.app')

@section('title', 'Konfigurasi Landing Page')

@section('content')

<x-page-header title="Konfigurasi Landing Page" subtitle="Konten website publik {{ $company['brand'] }}. Paket, harga & profil perusahaan tetap dikelola di Billing.">
    <x-slot:actions>
        <a href="{{ $siteUrl }}" target="_blank" rel="noopener" class="btn btn-primary">
            <i class="bx bx-link-external me-1" aria-hidden="true"></i>Buka Website
        </a>
    </x-slot:actions>
</x-page-header>

<div class="row g-3 mb-4">
    @foreach($stats as $stat)
        <div class="col-6 col-md-4 col-xl-2">
            <a href="{{ route($stat['route']) }}" class="card h-100 text-reset text-decoration-none">
                <div class="card-body">
                    <i class="bx {{ $stat['icon'] }} fs-3 text-primary" aria-hidden="true"></i>
                    <div class="fs-4 fw-bold mt-1">{{ $stat['value'] }}</div>
                    <div class="small text-muted">{{ $stat['label'] }}</div>
                </div>
            </a>
        </div>
    @endforeach
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <x-card title="Data dari Billing" subtitle="Ubah di Sistem → Konfigurasi (profil perusahaan) dan Master Data → Paket Layanan.">
            <dl class="row small mb-0">
                <dt class="col-sm-4">Nama</dt><dd class="col-sm-8">{{ $company['name'] ?? '-' }}</dd>
                <dt class="col-sm-4">Alamat</dt><dd class="col-sm-8">{{ $company['address'] ?? '-' }}</dd>
                <dt class="col-sm-4">Telepon</dt><dd class="col-sm-8">{{ $company['phone'] ?? '-' }}</dd>
                <dt class="col-sm-4">Email</dt><dd class="col-sm-8">{{ $company['email'] ?? '-' }}</dd>
            </dl>
        </x-card>
    </div>
    <div class="col-lg-6">
        <x-card title="Status">
            <ul class="list-unstyled small mb-0">
                <li class="mb-2">
                    <span class="badge bg-label-{{ $gatewayAvailable ? 'success' : 'warning' }} me-1">WhatsApp Gateway: {{ $gatewayAvailable ? 'aktif' : 'tidak aktif' }}</span>
                    {{ $gatewayAvailable
                        ? 'Pendaftaran dikirim otomatis ke WA Admin dan konfirmasi ke pendaftar.'
                        : 'Pendaftar diarahkan ke chat WA Admin (wa.me) dengan pesan otomatis.' }}
                </li>
                <li class="mb-2">
                    @if(blank($values['whatsapp_admin']))
                        <span class="badge bg-label-warning me-1">WA Admin belum diisi</span> sementara memakai telepon perusahaan dari Billing.
                    @else
                        <span class="badge bg-label-success me-1">WA Admin</span> {{ $values['whatsapp_admin'] }}
                    @endif
                </li>
                @if($unpublished > 0)
                    <li class="mb-2"><span class="badge bg-label-info me-1">{{ $unpublished }} paket</span> aktif di Billing tetapi belum dipublikasikan. <a href="{{ route('landing.admin.packages.index') }}">Atur tampilan paket</a></li>
                @endif
                @if($draftPromos > 0)
                    <li class="mb-2"><span class="badge bg-label-secondary me-1">{{ $draftPromos }} promo draft</span></li>
                @endif
                <li><span class="text-muted">Alamat website:</span> <a href="{{ $siteUrl }}" target="_blank" rel="noopener">{{ $siteUrl }}</a></li>
            </ul>
        </x-card>
    </div>
</div>

<form action="{{ route('landing.admin.settings.update') }}" method="POST" novalidate>
    @csrf
    @method('PUT')
    @include('landing::admin.partials.form-errors')

    <fieldset @cannot('landing.settings') disabled @endcannot>
        @foreach(\Landing\Support\LandingSettings::GROUPS as $group => $keys)
            <x-card :title="$group" class="mb-3">
                <div class="row">
                    @foreach($keys as $key)
                        @php([$label, , $type] = \Landing\Support\LandingSettings::FIELDS[$key])
                        @if($type === 'boolean')
                            <div class="col-12">
                                @include('landing::admin.partials.switch', ['name' => $key, 'label' => $label, 'checked' => $values[$key] === '1',
                                    'help' => 'Bila Gateway WA Billing (Sistem → Konfigurasi → Notifikasi) aktif. Bila tidak aktif / gagal, pendaftar otomatis diarahkan ke chat WA Admin.'])
                            </div>
                        @elseif(in_array($type, ['textarea', 'lines'], true))
                            <div class="col-12">
                                <x-form.textarea :name="$key" :label="$label" :rows="$type === 'lines' ? 5 : 3">{{ $values[$key] }}</x-form.textarea>
                            </div>
                        @else
                            <div class="col-md-6">
                                <x-form.input :name="$key" :label="$label" :value="$values[$key]" :type="$type === 'url' ? 'url' : 'text'"
                                              :placeholder="$type === 'phone' ? '08xxxxxxxxxx' : ''"
                                              :help="$key === 'maps_embed_url' ? 'Google Maps → Bagikan → Sematkan peta → salin alamat URL pada atribut src.' : null" />
                            </div>
                        @endif
                    @endforeach
                </div>
            </x-card>
        @endforeach
    </fieldset>

    @can('landing.settings')
        <div class="d-flex justify-content-end">
            <x-button.save>Simpan Pengaturan</x-button.save>
        </div>
    @endcan
</form>

@endsection
