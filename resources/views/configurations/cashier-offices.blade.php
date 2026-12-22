@extends('layouts.app')

@section('title', 'Kantor Kasir')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/vendor/libs/leaflet/leaflet.css') }}">
<style>
    #ko-map { height: 380px; border-radius: .5rem; z-index: 0; }
    .ko-row.active { background: rgba(105, 108, 255, .08); }
</style>
@endpush

@section('content')

<x-page-header title="Kantor Kasir" subtitle="Kasir (APK mode kasir dan loket web) hanya bisa menyimpan pembayaran tunai bila berada di dalam radius salah satu kantor aktif. Superadmin tidak dibatasi.">
    <x-slot:actions>
        <a href="{{ route('configurations.index') }}" class="btn btn-outline-secondary">Konfigurasi</a>
    </x-slot:actions>
</x-page-header>

@if($offices->where('is_active', true)->isEmpty())
    <div class="alert alert-warning"><i class="bx bx-info-circle me-1"></i>Belum ada kantor aktif, jadi kunci lokasi kasir <strong>belum berlaku</strong>. Tambahkan minimal satu kantor agar kasir wajib berada di kantor.</div>
@else
    <div class="alert alert-info"><i class="bx bx-map-pin me-1"></i>Kunci lokasi kasir <strong>aktif</strong>. Kasir di luar radius, dengan GPS kurang akurat (lebih dari ±{{ $maxAccuracy }} m), atau memakai lokasi palsu tidak bisa menyimpan pembayaran. Lokasi tiap transaksi tercatat di Log Audit.</div>
@endif

<div class="row g-4">
    <div class="col-lg-7">
        <form action="{{ $editing ? route('configurations.cashier-offices.update', $editing) : route('configurations.cashier-offices.store') }}" method="POST" class="card" id="ko-form">
            @csrf
            @if($editing) @method('PUT') @endif
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0">{{ $editing ? 'Ubah kantor: '.$editing->name : 'Tambah kantor' }}</h2>
                @if($editing)<a href="{{ route('configurations.cashier-offices') }}" class="btn btn-sm btn-outline-secondary">Batal ubah</a>@endif
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-sm-8">
                        <label for="name" class="form-label">Nama kantor</label>
                        <input type="text" name="name" id="name" maxlength="100" required class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $editing?->name) }}" placeholder="Mis. Kantor Pusat">
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-4">
                        <label for="radius_m" class="form-label">Radius (meter)</label>
                        <input type="number" name="radius_m" id="radius_m" min="{{ $radiusMin }}" max="{{ $radiusMax }}" step="1" required inputmode="numeric" class="form-control @error('radius_m') is-invalid @enderror" value="{{ old('radius_m', $editing?->radius_m ?? 50) }}">
                        @error('radius_m')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 mb-2">
                    <span class="form-label mb-0">Titik kantor <span class="text-muted small">— klik peta atau geser penanda</span></span>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="ko-here"><i class="bx bx-current-location me-1"></i>Pakai lokasi saya sekarang</button>
                </div>
                <div id="ko-map" aria-label="Peta titik kantor"></div>
                <div class="small text-muted mt-1" id="ko-here-msg" aria-live="polite"></div>

                <div class="row g-3 mt-1">
                    <div class="col-sm-6">
                        <label for="latitude" class="form-label">Latitude</label>
                        <input type="text" name="latitude" id="latitude" inputmode="decimal" required class="form-control @error('latitude') is-invalid @enderror" value="{{ old('latitude', $editing?->latitude) }}" placeholder="-7.6000000">
                        @error('latitude')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-6">
                        <label for="longitude" class="form-label">Longitude</label>
                        <input type="text" name="longitude" id="longitude" inputmode="decimal" required class="form-control @error('longitude') is-invalid @enderror" value="{{ old('longitude', $editing?->longitude) }}" placeholder="111.9000000">
                        @error('longitude')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="form-check form-switch mt-3">
                    <input type="hidden" name="is_active" value="0">
                    <input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active" @checked(old('is_active', $editing?->is_active ?? true))>
                    <label class="form-check-label" for="is_active">Aktif (kasir boleh melayani di kantor ini)</label>
                </div>
                <div class="form-text">Saran radius 30–100 m: cukup menutup gedung dan halaman. GPS di dalam ruangan bisa meleset 10–30 m, jadi radius di bawah 30 m bisa membuat kasir di dalam kantor ikut tertolak.</div>
            </div>
            <div class="card-footer d-flex justify-content-end">
                <button class="btn btn-primary"><i class="bx bx-save me-1"></i>{{ $editing ? 'Simpan perubahan' : 'Tambah kantor' }}</button>
            </div>
        </form>
    </div>

    <div class="col-lg-5">
        <div class="card">
            <div class="card-header"><h2 class="h6 mb-0">Daftar kantor</h2></div>
            @if($offices->isEmpty())
                <div class="card-body text-center text-muted py-5">
                    <i class="bx bx-building-house bx-lg d-block mb-2" aria-hidden="true"></i>
                    Belum ada kantor. Tambahkan lewat formulir di samping.
                </div>
            @else
                <ul class="list-group list-group-flush">
                    @foreach($offices as $office)
                        <li class="list-group-item ko-row {{ $editing?->id === $office->id ? 'active' : '' }}">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div>
                                    <div class="fw-semibold">{{ $office->name }}
                                        @if($office->is_active)<span class="badge bg-label-success ms-1">Aktif</span>@else<span class="badge bg-label-secondary ms-1">Nonaktif</span>@endif
                                    </div>
                                    <small class="text-muted">Radius {{ number_format($office->radius_m, 0, ',', '.') }} m · {{ number_format($office->latitude, 6, '.', '') }}, {{ number_format($office->longitude, 6, '.', '') }}</small>
                                </div>
                                <div class="d-flex gap-1 flex-shrink-0">
                                    <a href="{{ route('configurations.cashier-offices', ['ubah' => $office->id]) }}" class="btn btn-sm btn-outline-primary">Ubah</a>
                                    <form action="{{ route('configurations.cashier-offices.destroy', $office) }}" method="POST" onsubmit="return confirm('Hapus kantor {{ e(addslashes($office->name)) }}? Kasir tidak bisa lagi melayani dari lokasi ini.')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger" aria-label="Hapus {{ $office->name }}"><i class="bx bx-trash"></i></button>
                                    </form>
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script src="{{ asset('assets/vendor/libs/leaflet/leaflet.js') }}"></script>
<script>
(function () {
    var offices = @json($mapOffices);
    var editingId = @json($editing?->id);
    var lat = document.getElementById('latitude'), lng = document.getElementById('longitude'), radius = document.getElementById('radius_m');

    var map = L.map('ko-map').setView([-7.6, 111.9], 11);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map);

    // Kantor lain (abu-abu) sebagai acuan.
    var bounds = [];
    offices.forEach(function (o) {
        if (o.id === editingId) return;
        L.circle([o.lat, o.lng], { radius: o.r, color: o.active ? '#71dd37' : '#8592a3', weight: 1, fillOpacity: .12 })
            .addTo(map).bindTooltip(o.name + (o.active ? '' : ' (nonaktif)'));
        bounds.push([o.lat, o.lng]);
    });

    var marker = null, circle = null;
    function num(v) { var n = parseFloat(String(v).replace(',', '.')); return isFinite(n) ? n : null; }
    function draw(pan) {
        var la = num(lat.value), ln = num(lng.value), r = Math.max(1, num(radius.value) || 0);
        if (la === null || ln === null) return;
        if (!marker) {
            marker = L.marker([la, ln], { draggable: true }).addTo(map);
            marker.on('dragend', function () { var p = marker.getLatLng(); set(p.lat, p.lng, false); });
            circle = L.circle([la, ln], { radius: r, color: '#696cff', weight: 2, fillOpacity: .15 }).addTo(map);
        } else {
            marker.setLatLng([la, ln]);
            circle.setLatLng([la, ln]);
            circle.setRadius(r);
        }
        if (pan) map.fitBounds(circle.getBounds(), { maxZoom: 18, padding: [30, 30] });
    }
    function set(la, ln, pan) {
        lat.value = la.toFixed(7);
        lng.value = ln.toFixed(7);
        draw(pan);
    }

    map.on('click', function (e) { set(e.latlng.lat, e.latlng.lng, false); });
    [lat, lng, radius].forEach(function (el) { el.addEventListener('input', function () { draw(false); }); el.addEventListener('change', function () { draw(true); }); });

    if (num(lat.value) !== null && num(lng.value) !== null) draw(true);
    else if (bounds.length) map.fitBounds(bounds, { maxZoom: 16, padding: [30, 30] });

    var msg = document.getElementById('ko-here-msg');
    document.getElementById('ko-here').addEventListener('click', function () {
        if (!navigator.geolocation) { msg.textContent = 'Browser ini tidak bisa membaca lokasi.'; return; }
        msg.textContent = 'Membaca lokasi…';
        navigator.geolocation.getCurrentPosition(function (p) {
            set(p.coords.latitude, p.coords.longitude, true);
            msg.textContent = 'Lokasi terbaca (akurasi ±' + Math.round(p.coords.accuracy) + ' m). Periksa di peta, geser penanda bila perlu.';
        }, function (err) {
            msg.textContent = err.code === 1 ? 'Izin lokasi ditolak browser. Klik peta untuk memilih titik.' : 'Lokasi tidak terbaca. Klik peta untuk memilih titik.';
        }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
    });
})();
</script>
@endpush
