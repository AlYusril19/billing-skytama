{{-- Form customer (tambah & edit). $customer: model baru atau yang diedit. --}}
@php($c = $customer ?? new \App\Models\Customer)

@if($errors->any())
    <div class="alert alert-danger" role="alert">
        <strong>Data belum bisa disimpan.</strong> Periksa kembali isian yang ditandai merah.
    </div>
@endif

<p class="text-muted small mb-3">Kolom bertanda <span class="text-danger">*</span> wajib diisi.</p>

<x-card title="Identitas" class="mb-4">
    <div class="row">
        <div class="col-md-6">
            <x-form.input name="name" label="Nama Customer (sesuai KTP)" :value="$c->name" required autocomplete="off" />
        </div>
        <div class="col-md-6">
            <x-form.input name="alias" label="Nama Alias" :value="$c->alias" autocomplete="off" maxlength="150"
                          placeholder="mis. Ica, B. Lin sekolahan, Ferdi / P. Sulis"
                          help="Nama yang dikenal di lapangan bila berbeda dari KTP. Ikut dicari dan tampil di daftar penagihan." />
        </div>
        <div class="col-md-6">
            <x-form.select name="status" label="Status" :options="\App\Models\Customer::STATUSES" :selected="$c->status ?? 'prospect'" required />
        </div>
        <div class="col-md-6">
            <x-form.input name="company" label="Nama Perusahaan" :value="$c->company" />
        </div>
        <div class="col-md-6">
            <x-form.input name="pic" label="PIC / Penanggung Jawab" :value="$c->pic" />
        </div>
        <div class="col-md-6">
            <x-form.input name="nik" label="NIK" :value="$c->nik" inputmode="numeric" maxlength="16" required placeholder="16 digit" />
        </div>
        <div class="col-md-6">
            <x-form.input name="npwp" label="NPWP" :value="$c->npwp" />
        </div>
    </div>
</x-card>

<x-card title="Kontak" class="mb-4">
    <div class="row">
        <div class="col-md-6">
            <x-form.input name="phone" label="Nomor HP / WhatsApp" type="tel" :value="$c->phone" required placeholder="08xxxxxxxxxx" />
        </div>
        <div class="col-md-6">
            <x-form.input name="email" label="Email" type="email" :value="$c->email" />
        </div>
    </div>
</x-card>

<x-card title="Alamat & Lokasi Pemasangan" class="mb-4">
    <div class="row">
        <div class="col-md-6">
            <x-form.input name="village" label="Desa" :value="$c->village" />
        </div>
        <div class="col-md-6">
            <x-form.input name="installation_date" label="Tanggal Pemasangan" type="date" :value="$c->installation_date?->format('Y-m-d')" />
        </div>
        <div class="col-12">
            <x-form.textarea name="address" label="Alamat" required>{{ $c->address }}</x-form.textarea>
        </div>
        <div class="col-12">
            <x-form.input name="installation_location" label="Keterangan Lokasi Pemasangan" :value="$c->installation_location" placeholder="Mis. rumah cat hijau, dekat masjid" />
        </div>
        <div class="col-md-4">
            <x-form.input name="latitude" label="Latitude" :value="$c->latitude" inputmode="decimal" placeholder="-7.5" />
        </div>
        <div class="col-md-4">
            <x-form.input name="longitude" label="Longitude" :value="$c->longitude" inputmode="decimal" placeholder="112.4" />
        </div>
        <div class="col-md-4">
            <x-form.input name="google_maps_url" label="Link Google Maps" type="url" :value="$c->google_maps_url" required placeholder="https://maps.google.com/…" />
        </div>
    </div>
</x-card>

<x-card title="Lain-lain" class="mb-4">
    <x-form.textarea name="notes" label="Catatan">{{ $c->notes }}</x-form.textarea>

    <x-slot:footer>
        <div class="d-flex justify-content-end gap-2">
            <x-button.cancel :href="session('customers.list_url', route('customers.index'))" />
            <x-button.save />
        </div>
    </x-slot:footer>
</x-card>
