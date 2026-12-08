{{-- Form katalog layanan (tambah & edit). $serviceCatalog: model baru atau yang diedit. --}}
@php($catalog = $serviceCatalog ?? new \App\Models\ServiceCatalog)

@if($errors->any())
    <div class="alert alert-danger" role="alert">
        <strong>Data belum bisa disimpan.</strong> Periksa kembali isian yang ditandai merah.
    </div>
@endif

<p class="text-muted small mb-3">Kolom bertanda <span class="text-danger">*</span> wajib diisi.</p>

<x-card title="Informasi Katalog">
    <div class="row">
        <div class="col-md-6">
            <x-form.input name="name" label="Nama Katalog" :value="$catalog->name" required autocomplete="off"
                          placeholder="mis. Broadband Rumah" />
        </div>
        <div class="col-md-6">
            <x-form.select name="is_active" label="Status" :options="[1 => 'Aktif', 0 => 'Nonaktif']"
                           :selected="(int) ($catalog->exists ? $catalog->is_active : 1)" :placeholder="null" required
                           help="Katalog nonaktif tidak bisa dipilih saat membuat paket baru." />
        </div>
        <div class="col-md-6">
            <x-form.select name="service_type" label="Jenis Layanan" :options="\App\Models\ServiceCatalog::TYPES"
                           :selected="$catalog->service_type ?: 'broadband'" :placeholder="null" required
                           help="Dedicated: harga kesepakatan per pelanggan (pokok + biaya admin + BHP USO), tanpa PPPoE, dipantau lewat IP client dengan prioritas tinggi. Mitra reseller punya menu sendiri (Mitra Reseller)." />
        </div>
        @if($catalog->exists)
            <div class="col-md-6">
                <x-form.input name="code_display" label="Kode" :value="$catalog->code" disabled
                              help="Kode dibuat otomatis oleh sistem." />
            </div>
        @endif
        <div class="col-12">
            <x-form.textarea name="description" label="Deskripsi" rows="3">{{ $catalog->description }}</x-form.textarea>
        </div>
    </div>

    <x-slot:footer>
        <div class="d-flex justify-content-end gap-2">
            <x-button.cancel :href="route('service-catalogs.index')" />
            <x-button.save />
        </div>
    </x-slot:footer>
</x-card>
