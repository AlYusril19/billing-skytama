@extends('layouts.app')

@section('title', 'Peta Petugas')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/vendor/libs/leaflet/leaflet.css') }}">
<style>
    #pp-map { height: 560px; border-radius: .5rem; z-index: 0; }
    .pp-row { cursor: pointer; }
    .pp-row.active { background: #f0f0ff; }
    .pp-dot { width: .6rem; height: .6rem; border-radius: 50%; display: inline-block; }
    @media (max-width: 991.98px) { #pp-map { height: 420px; } }
</style>
@endpush

@section('content')

<x-page-header title="Peta Petugas" subtitle="Lokasi petugas kolektif saat bertugas & titik kunjungan/setoran. Data pribadi: setiap tampilan tercatat di audit.">
</x-page-header>

<div class="alert alert-info small py-2">
    Lokasi berkala (tiap ±{{ $interval }} menit) hanya tercatat saat petugas menekan <strong>Mulai bertugas</strong> di APK sampai <strong>Selesai</strong>;
    selama itu HP petugas menampilkan notifikasi "Lokasi dibagikan". Titik berkala dihapus otomatis setelah {{ $retention }} hari.
    Titik kunjungan/setoran disimpan bersama transaksinya.
</div>

<form method="GET" class="row g-2 align-items-end mb-3" id="pp-filter">
    <div class="col-sm-4 col-lg-3">
        <label for="tanggal" class="form-label">Tanggal</label>
        <input type="date" id="tanggal" name="tanggal" class="form-control" value="{{ $date }}" max="{{ today()->toDateString() }}">
    </div>
    <div class="col-sm-5 col-lg-4">
        <label for="petugas" class="form-label">Petugas</label>
        <select id="petugas" name="petugas" class="form-select">
            <option value="">Semua petugas</option>
            @foreach($collectors as $c)
                <option value="{{ $c->user_id }}" @selected($userId === $c->user_id)>{{ $c->user?->name }}{{ $c->is_active ? '' : ' (nonaktif)' }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-sm-3 col-lg-2"><button class="btn btn-primary w-100">Tampilkan</button></div>
</form>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header py-2 d-flex justify-content-between align-items-center"><span class="fw-semibold">Petugas</span><small class="text-muted" id="pp-updated"></small></div>
            <div class="list-group list-group-flush" id="pp-list"><div class="list-group-item small text-muted">Memuat…</div></div>
        </div>
    </div>
    <div class="col-lg-8">
        <div id="pp-map" role="region" aria-label="Peta lokasi petugas"></div>
        <div class="small text-muted mt-2">
            <span class="pp-dot bg-success"></span> sedang bertugas &nbsp;
            <span class="pp-dot bg-secondary"></span> tidak bertugas (posisi terakhir) &nbsp;
            <span class="pp-dot" style="background:#ff9f43"></span> titik kunjungan/setoran &nbsp; — garis = jejak bertugas
        </div>
    </div>
</div>

@push('scripts')
<script src="{{ asset('assets/vendor/libs/leaflet/leaflet.js') }}"></script>
<script>
(function () {
    var dataUrl = @json(route('collection.locations.data'));
    var params = new URLSearchParams({ tanggal: @json($date) });
    @if($userId) params.set('petugas', @json($userId)); @endif

    var map = L.map('pp-map').setView([-7.6, 111.9], 11);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19, attribution: '&copy; OpenStreetMap',
    }).addTo(map);
    var layer = L.layerGroup().addTo(map);
    var bounds = [];
    var colors = ['#696cff', '#03c3ec', '#71dd37', '#ff3e1d', '#8592a3', '#e83e8c', '#20c997', '#fd7e14'];
    var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
    var time = function (iso) { if (!iso) return '-'; var d = new Date(iso); return d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }); };
    var ago = function (iso) {
        if (!iso) return 'belum ada data';
        var m = Math.round((Date.now() - new Date(iso).getTime()) / 60000);
        return m < 1 ? 'baru saja' : m < 60 ? m + ' menit lalu' : m < 1440 ? Math.floor(m / 60) + ' jam lalu' : new Date(iso).toLocaleString('id-ID');
    };
    var rows = {};

    function draw(collectors) {
        layer.clearLayers(); bounds = [];
        collectors.forEach(function (c, i) {
            var color = colors[i % colors.length];
            var group = L.featureGroup();
            if (c.trail.length > 1) {
                L.polyline(c.trail.map(function (p) { return [p.lat, p.lng]; }), { color: color, weight: 3, opacity: .7 }).addTo(group);
            }
            c.visits.forEach(function (v) {
                L.circleMarker([v.lat, v.lng], { radius: 7, color: '#ff9f43', fillColor: '#ff9f43', fillOpacity: .9 })
                    .bindPopup('<strong>' + esc(c.name) + '</strong><br>' + esc(v.status) + (v.customer ? '<br>' + esc(v.customer) : '')
                        + (v.receipt ? '<br>Kwitansi ' + esc(v.receipt) : '') + '<br>' + time(v.at) + (v.acc ? ' · akurasi ±' + v.acc + ' m' : ''))
                    .addTo(group);
            });
            if (c.last) {
                L.circleMarker([c.last.lat, c.last.lng], { radius: 10, color: '#fff', weight: 2, fillColor: c.on_duty ? '#71dd37' : '#8592a3', fillOpacity: 1 })
                    .bindPopup('<strong>' + esc(c.name) + '</strong><br>' + (c.on_duty ? 'Sedang bertugas sejak ' + time(c.duty_since) : 'Tidak bertugas')
                        + '<br>Posisi terakhir ' + time(c.last.at) + (c.last.acc ? ' · ±' + c.last.acc + ' m' : ''))
                    .bindTooltip(esc(c.name), { permanent: true, direction: 'top', offset: [0, -8] })
                    .addTo(group);
            }
            group.addTo(layer);
            if (group.getLayers().length) bounds.push(group.getBounds());
            rows[c.user_id] = group;
        });
        if (bounds.length) {
            var b = bounds[0];
            bounds.slice(1).forEach(function (x) { b.extend(x); });
            map.fitBounds(b.pad(0.2), { maxZoom: 16 });
        }
    }

    function list(collectors) {
        var el = document.getElementById('pp-list');
        if (!collectors.length) { el.innerHTML = '<div class="list-group-item small text-muted">Tidak ada petugas.</div>'; return; }
        el.innerHTML = collectors.map(function (c) {
            return '<div class="list-group-item pp-row" data-user="' + c.user_id + '">'
                + '<div class="d-flex justify-content-between"><span class="fw-semibold">' + esc(c.name) + '</span>'
                + (c.on_duty ? '<span class="badge bg-success">Bertugas</span>' : '<span class="badge bg-label-secondary">Tidak bertugas</span>') + '</div>'
                + '<small class="text-muted d-block">' + esc(c.team || 'Tanpa tim') + ' · terakhir terlihat ' + esc(ago(c.last && c.last.at)) + '</small>'
                + '<small class="d-block">' + c.trail.length + ' titik jejak · ' + c.visits.length + ' titik kunjungan'
                + (c.sessions.length ? ' · bertugas ' + c.sessions.map(function (s) { return time(s.started_at) + '–' + (s.ended_at ? time(s.ended_at) : 'sekarang'); }).join(', ') : '') + '</small></div>';
        }).join('');
        el.querySelectorAll('.pp-row').forEach(function (r) {
            r.addEventListener('click', function () {
                el.querySelectorAll('.pp-row').forEach(function (x) { x.classList.remove('active'); });
                r.classList.add('active');
                var g = rows[r.dataset.user];
                if (g && g.getLayers().length) map.fitBounds(g.getBounds().pad(0.3), { maxZoom: 17 });
            });
        });
    }

    async function load(refresh) {
        try {
            var q = new URLSearchParams(params); if (refresh) q.set('refresh', 1); // penyegaran otomatis tidak diaudit ulang
            var res = await fetch(dataUrl + '?' + q.toString(), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
            var json = await res.json();
            list(json.data.collectors); draw(json.data.collectors);
            document.getElementById('pp-updated').textContent = 'diperbarui ' + new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
        } catch (e) {
            document.getElementById('pp-list').innerHTML = '<div class="list-group-item small text-danger">Gagal memuat data lokasi.</div>';
        }
    }
    load();
    // Hari ini: segarkan tiap 2 menit agar posisi petugas yang sedang bertugas ikut bergerak.
    if (params.get('tanggal') === @json(today()->toDateString())) setInterval(function () { load(true); }, 120000);
})();
</script>
@endpush

@endsection
