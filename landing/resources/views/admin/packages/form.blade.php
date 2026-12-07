@extends('layouts.app')

@section('title', 'Tampilan Paket '.$package->name)

@section('content')

<x-page-header title="Tampilan Paket: {{ $package->name }}" subtitle="Info pemasaran yang tampil di halaman detail paket website.">
    <x-slot:actions>
        <x-button.cancel :href="route('landing.admin.packages.index')">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<form action="{{ route('landing.admin.packages.update', $package) }}" method="POST" novalidate>
    @csrf
    @method('PUT')
    @include('landing::admin.partials.form-errors')

    <div class="row g-3">
        <div class="col-lg-4">
            <x-card title="Data Billing" subtitle="Hanya baca. Ubah di Master Data → Paket Layanan.">
                <dl class="small mb-0">
                    <dt>Nama paket</dt><dd>{{ $package->name }} <span class="text-muted">({{ $package->package_code }})</span></dd>
                    <dt>Katalog</dt><dd>{{ $package->catalog?->name ?? '-' }}</dd>
                    <dt>Kecepatan</dt><dd>{{ $package->download_speed ?: '-' }}{{ $package->upload_speed ? ' / '.$package->upload_speed : '' }}</dd>
                    <dt>Harga bulanan</dt><dd>Rp{{ number_format((float) $package->monthly_price, 0, ',', '.') }}</dd>
                    <dt>Biaya pasang</dt><dd>Rp{{ number_format((float) $package->installation_fee, 0, ',', '.') }}</dd>
                    <dt>Status Billing</dt><dd>{{ $package->is_active && $package->catalog?->is_active ? 'Aktif' : 'Nonaktif (tidak akan tampil di website)' }}</dd>
                </dl>
            </x-card>
        </div>
        <div class="col-lg-8">
            <x-card title="Publikasi">
                <div class="row">
                    <div class="col-md-6">
                        <x-form.select name="status" label="Status di landing page" :options="\Landing\Models\PackageDisplay::STATUSES" :selected="$display->status" :placeholder="null" required
                                       help="Arsip tidak mengubah paket atau layanan pelanggan di Billing." />
                    </div>
                    <div class="col-md-3">
                        <x-form.input type="number" name="sort_order" label="Urutan" :value="$display->sort_order ?? 0" min="0" />
                    </div>
                    <div class="col-md-3">
                        <x-form.input name="badge" label="Label" :value="$display->badge" placeholder="mis. Terlaris" maxlength="40" />
                    </div>
                    <div class="col-md-8">
                        <x-form.input name="tagline" label="Tagline" :value="$display->tagline" placeholder="mis. Cocok untuk keluarga 3–5 perangkat" maxlength="150" />
                    </div>
                    <div class="col-md-4">
                        <x-form.input name="slug" label="Slug URL" :value="$display->slug" help="Kosong = dibuat dari nama paket." />
                    </div>
                </div>
            </x-card>

            <x-card title="Info Pemasaran" class="mt-3">
                <div class="row">
                    @foreach(['highlights' => ['Keunggulan (satu per baris)', 'Tampil sebagai daftar centang di kartu paket. Contoh: Unlimited, Support 24/7.'],
                              'facilities' => ['Fasilitas yang diperoleh (satu per baris)', 'Contoh: Router WiFi dipinjamkan, Instalasi kabel hingga 100 m.']] as $field => [$fieldLabel, $fieldHelp])
                        @php($lines = old($field, $display->{$field} ?? []))
                        <div class="col-md-6 mb-3">
                            <label for="{{ $field }}" class="form-label">{{ $fieldLabel }}</label>
                            <textarea id="{{ $field }}" name="{{ $field }}" rows="5" class="form-control @error($field.'*') is-invalid @enderror" aria-describedby="{{ $field }}-help">{{ implode("\n", is_array($lines) ? $lines : [$lines]) }}</textarea>
                            <div id="{{ $field }}-help" class="form-text">{{ $fieldHelp }}</div>
                            @error($field.'*')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    @endforeach
                    <div class="col-12">
                        <x-form.textarea name="usage_note" label="Keterangan penggunaan" rows="3">{{ $display->usage_note }}</x-form.textarea>
                    </div>
                    <div class="col-12">
                        @include('landing::admin.partials.rich-editor', ['name' => 'extra_info', 'label' => 'Informasi tambahan', 'value' => $display->extra_info, 'rows' => 6, 'height' => 300])
                    </div>
                </div>
                <x-slot:footer>
                    <div class="d-flex justify-content-end gap-2">
                        <x-button.cancel :href="route('landing.admin.packages.index')" />
                        @include('landing::admin.partials.preview-button', ['url' => route('landing.admin.packages.preview', $package)])
                        <x-button.save />
                    </div>
                </x-slot:footer>
            </x-card>
        </div>
    </div>
</form>

@endsection
