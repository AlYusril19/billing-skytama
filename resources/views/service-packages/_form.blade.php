{{-- Form paket layanan (tambah & edit). $servicePackage: model yang diedit (opsional), $catalogs: katalog aktif. --}}
@php
    $package = $servicePackage ?? new \App\Models\ServicePackage;
    $catalogOptions = $catalogs->pluck('name', 'id')->all();

    // Katalog paket yang sedang diedit tetap bisa dipilih walau sudah nonaktif.
    if ($package->exists && $package->service_catalog_id && ! isset($catalogOptions[$package->service_catalog_id]) && $package->catalog) {
        $catalogOptions[$package->service_catalog_id] = $package->catalog->name.' (nonaktif)';
    }
@endphp

@if($errors->any())
    <div class="alert alert-danger" role="alert">
        <strong>Data belum bisa disimpan.</strong> Periksa kembali isian yang ditandai merah.
    </div>
@endif

<p class="text-muted small mb-3">Kolom bertanda <span class="text-danger">*</span> wajib diisi.</p>

<x-card title="Informasi Paket" class="mb-4">
    <div class="row">
        <div class="col-md-6">
            <x-form.select name="service_catalog_id" label="Katalog Layanan" :options="$catalogOptions"
                           :selected="$package->service_catalog_id" placeholder="-- Pilih katalog --" required
                           help="{{ $catalogOptions === [] ? 'Belum ada katalog aktif. Tambahkan katalog terlebih dahulu.' : null }}" />
        </div>
        <div class="col-md-6">
            <x-form.input name="name" label="Nama Paket" :value="$package->name" required autocomplete="off"
                          placeholder="mis. Home 20 Mbps" />
        </div>
        <div class="col-md-6">
            <x-form.select name="is_active" label="Status" :options="[1 => 'Aktif', 0 => 'Nonaktif']"
                           :selected="(int) ($package->exists ? $package->is_active : 1)" :placeholder="null" required
                           help="Paket nonaktif tidak bisa dipilih untuk layanan baru." />
        </div>
        @if($package->exists)
            <div class="col-md-6">
                <x-form.input name="code_display" label="Kode" :value="$package->package_code" disabled
                              help="Kode dibuat otomatis oleh sistem." />
            </div>
        @endif
        <div class="col-12">
            <x-form.textarea name="description" label="Deskripsi" rows="3">{{ $package->description }}</x-form.textarea>
        </div>
    </div>
</x-card>

<x-card title="Kecepatan & Harga" class="mb-4">
    <div class="row">
        <div class="col-md-6">
            <x-form.input name="download_speed" label="Kecepatan Unduh (Mbps)" type="number" min="1" inputmode="numeric"
                          :value="$package->download_speed" required />
        </div>
        <div class="col-md-6">
            <x-form.input name="upload_speed" label="Kecepatan Unggah (Mbps)" type="number" min="1" inputmode="numeric"
                          :value="$package->upload_speed" required />
        </div>
        <div class="col-md-6">
            <x-form.input name="monthly_price" label="Harga Bulanan (Rp)" type="number" min="0" step="1" inputmode="numeric"
                          :value="$package->exists ? (int) $package->monthly_price : ''" required placeholder="150000"
                          help="Menjadi harga default saat paket dipilih untuk layanan pelanggan." />
        </div>
        <div class="col-md-6">
            <x-form.input name="installation_fee" label="Biaya Instalasi (Rp)" type="number" min="0" step="1" inputmode="numeric"
                          :value="$package->exists ? (int) $package->installation_fee : ''" placeholder="0"
                          help="Kosongkan atau isi 0 bila gratis." />
        </div>
    </div>

    <x-slot:footer>
        <div class="d-flex justify-content-end gap-2">
            <x-button.cancel :href="route('service-packages.index')" />
            <x-button.save />
        </div>
    </x-slot:footer>
</x-card>
