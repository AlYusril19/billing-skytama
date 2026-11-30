{{-- Form router MikroTik. $router: NetworkRouter (baru / lama) --}}
@if($errors->any())
    <div class="alert alert-danger" role="alert">
        <strong>Router belum bisa disimpan.</strong> Periksa kembali isian yang ditandai merah.
    </div>
@endif

<p class="text-muted small mb-3">Kolom bertanda <span class="text-danger">*</span> wajib diisi.</p>

<x-card title="Identitas" class="mb-4">
    <div class="row">
        <div class="col-md-6">
            <x-form.input name="name" label="Nama Router" :value="$router->name" required placeholder="Contoh: POP Desa Sukamaju" />
        </div>
        <div class="col-md-6">
            <x-form.input name="location" label="Lokasi" :value="$router->location" />
        </div>
    </div>
</x-card>

<x-card title="Akses API" subtitle="Gunakan user khusus Billing dengan group minimal (read, write, api) dan batasi alamatnya ke IP server Billing / VPN." class="mb-4">
    <div class="row">
        <div class="col-md-6">
            <x-form.input name="host" label="Host / IP" :value="$router->host" required placeholder="10.10.0.1" help="IP VPN / jaringan manajemen, bukan IP publik." />
        </div>
        <div class="col-md-3">
            <x-form.input type="number" name="port" label="Port API" :value="$router->port" min="1" max="65535" required help="8728 = API, 8729 = API-SSL" />
        </div>
        <div class="col-md-3">
            <x-form.input type="number" name="timeout" label="Timeout (detik)" :value="$router->timeout" min="2" max="60" required />
        </div>
        <div class="col-md-6">
            <x-form.input name="username" label="User API" :value="$router->username" required autocomplete="off" />
        </div>
        <div class="col-md-6">
            <x-form.input type="password" name="password" label="Password API" value="" :required="! $router->exists" autocomplete="new-password"
                          :help="$router->exists ? 'Kosongkan bila tidak diganti. Password tersimpan terenkripsi.' : 'Tersimpan terenkripsi dan tidak pernah ditampilkan lagi.'" />
        </div>
        <div class="col-12">
            <input type="hidden" name="use_ssl" value="0">
            <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" role="switch" id="use_ssl" name="use_ssl" value="1" @checked(old('use_ssl', $router->use_ssl))>
                <label class="form-check-label" for="use_ssl">Pakai API-SSL (TLS)</label>
            </div>
        </div>
    </div>
</x-card>

<x-card title="Suspend" class="mb-4">
    <div class="row">
        <div class="col-md-6">
            <x-form.input name="isolation_profile" label="Profile Isolir" :value="$router->isolation_profile"
                          help="Profile PPP untuk pelanggan terisolir (mis. expired). Kosong = suspend dengan disable secret." />
        </div>
        <div class="col-md-6">
            <input type="hidden" name="is_active" value="0">
            <div class="form-check form-switch mt-md-4">
                <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" @checked(old('is_active', $router->is_active ?? true))>
                <label class="form-check-label" for="is_active">Router aktif (ikut sync, monitoring, dan tindakan)</label>
            </div>
        </div>
        <div class="col-12">
            <x-form.textarea name="notes" label="Catatan">{{ $router->notes }}</x-form.textarea>
        </div>
    </div>
</x-card>

<div class="d-flex gap-2">
    <x-button.save />
    <x-button.cancel :href="$router->exists ? route('network.routers.show', $router) : route('network.routers.index')" />
</div>
