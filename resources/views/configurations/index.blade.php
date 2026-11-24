@extends('layouts.app')

@section('title', 'Konfigurasi')

@php
    $selectOptions = [
        'billing_mode' => [
            'global' => 'Global — semua layanan jatuh tempo di tanggal penagihan periode',
            'per_service' => 'Per layanan — jatuh tempo mengikuti tanggal tagih tiap layanan',
        ],
        'auto_generate_enabled' => [
            '0' => 'Nonaktif — generate manual dari menu Periode',
            '1' => 'Aktif — periode & billing dibuat otomatis setiap bulan',
        ],
    ];

    $numberRange = [
        'billing_day' => [1, 28],
        'auto_generate_day' => [1, 28],
        'suspend_after_days' => [0, 365],
    ];

    $groups = [
        'Perusahaan' => [$companyConfigurations, 'Ditampilkan pada invoice.'],
        'Penagihan' => [$billingConfigurations, 'Aturan pembuatan tagihan dan suspend.'],
        'Layanan' => [$serviceConfigurations, null],
        'Umum' => [$generalConfigurations, null],
    ];
@endphp

@section('content')

<x-page-header title="Konfigurasi" subtitle="Pengaturan perusahaan, penagihan, dan aplikasi" />

@if($errors->any())
    <div class="alert alert-danger" role="alert">
        <strong>Konfigurasi belum tersimpan.</strong> Periksa kembali isian yang ditandai merah.
    </div>
@endif

<form action="{{ route('configurations.update') }}" method="POST" enctype="multipart/form-data" novalidate>
    @csrf
    @method('PUT')

    @foreach($groups as $title => [$configurations, $subtitle])
        @continue($configurations->isEmpty())

        <x-card :title="$title" :subtitle="$subtitle" class="mb-4">
            <div class="row">
                @foreach($configurations as $configuration)
                    @php
                        $key = $configuration->key;
                        $field = "configurations[{$key}]";
                        $errorKey = "configurations.{$key}";
                        $label = $configuration->description ?: \Illuminate\Support\Str::headline($key);
                    @endphp

                    <div class="col-md-6">
                        @if($key === 'company_logo')
                            <div class="mb-3">
                                <label for="cfg-{{ $key }}" class="form-label">{{ $label }}</label>
                                <input id="cfg-{{ $key }}" type="file" name="{{ $field }}" accept=".jpg,.jpeg,.png,.webp"
                                       class="form-control @error($errorKey) is-invalid @enderror"
                                       aria-describedby="cfg-{{ $key }}-help">
                                <div id="cfg-{{ $key }}-help" class="form-text">JPG/PNG/WEBP, maks 2 MB. Kosongkan bila tidak diganti.</div>
                                @error($errorKey)<div class="invalid-feedback">{{ $message }}</div>@enderror

                                @if($configuration->value)
                                    <img src="{{ \Illuminate\Support\Str::startsWith($configuration->value, ['http://', 'https://']) ? $configuration->value : asset('storage/'.$configuration->value) }}"
                                         alt="Logo perusahaan saat ini" class="mt-2 border rounded p-1" style="max-height: 70px; max-width: 220px;">
                                @endif
                            </div>

                        @elseif(isset($selectOptions[$key]))
                            <x-form.select :name="$field" :label="$label" :options="$selectOptions[$key]"
                                           :selected="$configuration->value" :placeholder="null" id="cfg-{{ $key }}" />

                        @elseif($key === 'company_address')
                            <x-form.textarea :name="$field" :label="$label" rows="2" id="cfg-{{ $key }}">{{ $configuration->value }}</x-form.textarea>

                        @else
                            @php([$min, $max] = $numberRange[$key] ?? [null, null])
                            <x-form.input :name="$field" :label="$label" :value="$configuration->value" id="cfg-{{ $key }}"
                                          :type="$configuration->type === 'integer' ? 'number' : ($key === 'company_email' ? 'email' : 'text')"
                                          :min="$min" :max="$max" />
                        @endif
                    </div>
                @endforeach
            </div>

            @if($title === 'Penagihan')
                <div class="alert alert-info small mb-0" role="note">
                    <strong>Generate otomatis</strong> berjalan setiap hari pukul 01:00 WIB mulai tanggal generate.
                    Periode bulan berjalan dibuat otomatis (jatuh tempo = tanggal penagihan global), lalu hanya layanan aktif
                    yang belum punya tagihan di periode itu yang ditagih. Server harus menjalankan
                    <code>php artisan schedule:run</code> setiap menit.
                </div>
            @endif
        </x-card>
    @endforeach

    <div class="d-flex justify-content-end mb-4">
        <x-button.save>Simpan Konfigurasi</x-button.save>
    </div>
</form>

@endsection
