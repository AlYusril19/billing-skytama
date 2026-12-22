@extends('layouts.app')

@section('title', 'Kasir')

@php($rp = fn ($v) => 'Rp'.number_format((float) $v, 0, ',', '.'))

@section('content')

<x-page-header title="Kasir" subtitle="Pembayaran tunai di loket. Tersimpan langsung, kwitansi 58mm tercetak otomatis.">
    <x-slot:actions>
        <a href="{{ route('cashier.report') }}" class="btn btn-outline-primary">
            <i class="bx bx-spreadsheet me-1" aria-hidden="true"></i>Laporan Kas Hari Ini
        </a>
    </x-slot:actions>
</x-page-header>

@if($geofence)
    <div class="alert alert-secondary d-flex align-items-start gap-2" id="geo-status" role="status" aria-live="polite">
        <i class="bx bx-loader-alt bx-spin mt-1" aria-hidden="true" id="geo-icon"></i>
        <div class="flex-grow-1"><strong id="geo-title">Memeriksa lokasi…</strong><div class="small" id="geo-text">Kasir hanya bisa melayani di area kantor. Izinkan browser membaca lokasi.</div></div>
        <button type="button" class="btn btn-sm btn-outline-secondary d-none" id="geo-retry">Cek ulang</button>
    </div>
@endif
@error('location')<div class="alert alert-danger"><i class="bx bx-map-pin me-1"></i>{{ $message }}</div>@enderror

<div class="row g-3 mb-3">
    <div class="col-6 col-md-3"><x-stat label="Transaksi saya hari ini" :value="$today['count']" icon="bx-receipt" /></div>
    <div class="col-6 col-md-3"><x-stat label="Uang tunai di laci" :value="$today['cash_kept']" money icon="bx-wallet" color="success" /></div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <x-card title="1. Pelanggan">
            @include('collection.partials.select2')
            <label for="cashier-customer" class="form-label">Cari pelanggan</label>
            <select id="cashier-customer" class="form-select" data-url="{{ route('cashier.customers') }}"
                    data-placeholder="Ketik nama, alias, kode, No. HP, atau desa…" aria-describedby="cashier-customer-help">
                @if($customer)<option value="{{ $customer->id }}" selected>{{ $customer->displayName() }} — {{ $customer->customer_code }}</option>@endif
            </select>
            <div id="cashier-customer-help" class="form-text">Minimal 2 huruf. Tekan Enter untuk memilih.</div>

            @if($customer)
                <div class="d-flex align-items-center gap-3 mt-3 p-3 rounded bg-lighter">
                    <span class="avatar flex-shrink-0"><span class="avatar-initial rounded bg-label-primary"><i class="bx bx-user" aria-hidden="true"></i></span></span>
                    <div>
                        <div class="fw-semibold"><x-customer-name :customer="$customer" /></div>
                        <small class="text-muted">{{ $customer->customer_code }}@if($customer->village) · {{ $customer->village }}@endif @if($customer->phone) · {{ $customer->phone }}@endif</small>
                    </div>
                </div>
            @endif
        </x-card>

        @if($customer)
        <x-card title="2. Tagihan yang dibayar" class="mt-4">
            @if($bills->isEmpty())
                <x-empty text="Pelanggan ini tidak punya tagihan yang belum lunas." />
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <caption class="visually-hidden">Tagihan belum lunas</caption>
                        <thead>
                            <tr>
                                <th scope="col" style="width:36px"><input type="checkbox" class="form-check-input" id="pick-all" checked aria-label="Pilih semua tagihan"></th>
                                <th scope="col">Periode</th>
                                <th scope="col">Invoice</th>
                                <th scope="col">Jatuh tempo</th>
                                <th scope="col" class="text-end">Sisa</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($bills as $bill)
                                @php($period = $bill->billingPeriod ? \Carbon\Carbon::create($bill->billingPeriod->year, $bill->billingPeriod->month, 1)->translatedFormat('F Y') : '-')
                                <tr>
                                    <td><input type="checkbox" class="form-check-input pick-bill" name="billing_ids[]" form="cashier-form" value="{{ $bill->id }}"
                                               data-amount="{{ $bill->outstandingAmount() }}" checked aria-label="Bayar {{ $period }}"></td>
                                    <td class="fw-semibold">{{ $period }}</td>
                                    <td class="small">{{ $bill->invoice_number }}</td>
                                    <td class="small {{ $bill->isOverdue() ? 'text-danger' : '' }}">{{ $bill->due_date?->format('d/m/Y') }}@if($bill->isOverdue()) · lewat {{ $bill->daysPastDue() }} hr @endif</td>
                                    <td class="text-end fw-semibold">{{ $rp($bill->outstandingAmount()) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="form-text mb-0 mt-2">Uang dipakai untuk tagihan terlama lebih dulu. Bila uang kurang, tagihan terakhir dibayar sebagian.</p>
            @endif
        </x-card>
        @endif
    </div>

    <div class="col-lg-5">
        @if($customer)
        <form id="cashier-form" action="{{ route('cashier.store') }}" method="POST" novalidate>
            @csrf
            <input type="hidden" name="customer_id" value="{{ $customer->id }}">
            <input type="hidden" name="latitude" id="geo-lat">
            <input type="hidden" name="longitude" id="geo-lng">
            <input type="hidden" name="accuracy" id="geo-acc">
            <x-card title="3. Pembayaran tunai">
                <div class="d-flex justify-content-between align-items-baseline mb-3">
                    <span class="text-muted">Total tagihan dipilih</span>
                    <span class="h4 mb-0" id="selected-total">Rp0</span>
                </div>

                <label for="cash_received" class="form-label">Uang diterima</label>
                <div class="input-group input-group-lg">
                    <span class="input-group-text">Rp</span>
                    <input type="number" id="cash_received" name="cash_received" min="1" step="1" inputmode="numeric"
                           class="form-control @error('cash_received') is-invalid @enderror" value="{{ old('cash_received') }}" required autocomplete="off">
                </div>
                @error('cash_received')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                @error('billing_ids')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                @error('amount')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                <div class="d-flex flex-wrap gap-1 mt-2" aria-label="Nominal cepat">
                    <button type="button" class="btn btn-sm btn-outline-primary" data-cash="exact">Uang pas</button>
                    @foreach([50000, 100000, 150000, 200000, 300000] as $quick)
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-cash="{{ $quick }}">{{ number_format($quick / 1000, 0) }}rb</button>
                    @endforeach
                </div>

                <div class="mt-3 p-3 rounded bg-lighter" aria-live="polite">
                    <div class="d-flex justify-content-between"><span>Dibayar ke tagihan</span><strong id="to-bills">Rp0</strong></div>
                    <div class="d-flex justify-content-between" id="row-change"><span>Kembalian</span><strong class="text-success fs-5" id="change">Rp0</strong></div>
                    <div class="d-flex justify-content-between d-none" id="row-deposit"><span>Dititipkan (deposit)</span><strong class="text-primary" id="deposit">Rp0</strong></div>
                    <div class="small text-warning mt-1 d-none" id="partial-note"></div>
                </div>

                <div class="form-check mt-3">
                    <input class="form-check-input" type="checkbox" name="to_deposit" value="1" id="to_deposit" @checked(old('to_deposit'))>
                    <label class="form-check-label" for="to_deposit">Sisa uang dititipkan sebagai deposit (tidak dikembalikan)</label>
                    <div class="form-text">Hanya bisa bila semua tagihan pelanggan ini ikut dilunasi.</div>
                </div>

                <label for="notes" class="form-label mt-3">Catatan <span class="text-muted">(opsional)</span></label>
                <input type="text" id="notes" name="notes" maxlength="255" class="form-control" value="{{ old('notes') }}">

                <button type="submit" class="btn btn-primary btn-lg w-100 mt-4" id="cashier-submit">
                    <i class="bx bx-printer me-1" aria-hidden="true"></i>Simpan & Cetak Kwitansi
                </button>
                <p class="form-text text-center mb-0 mt-2">Metode: <strong>Tunai</strong>. Pembayaran langsung sah, tanpa pengesahan.</p>
            </x-card>
        </form>
        @else
            <x-card>
                <div class="text-center text-muted py-4">
                    <i class="bx bx-search-alt bx-lg d-block mb-2" aria-hidden="true"></i>
                    Cari pelanggan terlebih dahulu untuk melihat tagihannya.
                </div>
            </x-card>
        @endif
    </div>
</div>

@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const rp = (v) => 'Rp' + Math.round(v).toLocaleString('id-ID');
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    // 1. Cari pelanggan (Select2 + pencarian server). Memilih = buka tagihannya.
    const search = document.getElementById('cashier-customer');
    if (search && window.jQuery && jQuery.fn.select2) {
        jQuery(search).select2({
            theme: 'bootstrap-5', width: '100%', language: 'id',
            placeholder: search.dataset.placeholder, minimumInputLength: 2,
            ajax: { url: search.dataset.url, delay: 250, dataType: 'json', data: (p) => ({ q: p.term }), cache: true },
            templateResult: function (item) {
                if (!item.id || item.loading) return item.text;
                return jQuery('<div class="d-flex justify-content-between gap-2"><div><div class="fw-semibold">' + esc(item.name)
                    + (item.alias ? ' <span class="text-muted fw-normal">(' + esc(item.alias) + ')</span>' : '') + '</div>'
                    + '<small class="text-muted">' + esc(item.code) + (item.village ? ' · ' + esc(item.village) : '') + (item.phone ? ' · ' + esc(item.phone) : '') + '</small></div>'
                    + (item.bills ? '<span class="badge bg-label-danger align-self-center">' + item.bills + ' tagihan · ' + rp(item.outstanding) + '</span>'
                                  : '<span class="badge bg-label-success align-self-center">Lunas</span>') + '</div>');
            },
        });
        jQuery(search).on('select2:select', (e) => { location.href = '{{ route('cashier.index') }}?pelanggan=' + e.params.data.id; });
        @unless($customer) jQuery(search).select2('open'); @endunless
    }

    // Kunci lokasi kasir: baca lokasi browser, cek ke server, kunci tombol simpan bila di luar kantor.
    const geo = { required: @json($geofence), allowed: !@json($geofence) };
    const submitBtn = document.getElementById('cashier-submit');
    function geoShow(kind, title, text) {
        const box = document.getElementById('geo-status');
        if (!box) return;
        box.className = 'alert d-flex align-items-start gap-2 alert-' + kind;
        document.getElementById('geo-icon').className = 'bx mt-1 ' + ({ success: 'bx-check-circle', danger: 'bx-error-circle', warning: 'bx-error', secondary: 'bx-loader-alt bx-spin' }[kind]);
        document.getElementById('geo-title').textContent = title;
        document.getElementById('geo-text').textContent = text;
        document.getElementById('geo-retry').classList.toggle('d-none', kind === 'success' || kind === 'secondary');
        if (submitBtn) submitBtn.disabled = !geo.allowed;
    }
    function geoCheck() {
        geo.allowed = false;
        geoShow('secondary', 'Memeriksa lokasi…', 'Kasir hanya bisa melayani di area kantor. Izinkan browser membaca lokasi.');
        if (!navigator.geolocation) { geoShow('danger', 'Lokasi tidak bisa dibaca', 'Browser ini tidak mendukung lokasi. Pakai Chrome terbaru.'); return; }
        navigator.geolocation.getCurrentPosition(function (p) {
            const c = { latitude: p.coords.latitude, longitude: p.coords.longitude, accuracy: Math.round(p.coords.accuracy) };
            ['lat', 'lng', 'acc'].forEach((k, i) => { const f = document.getElementById('geo-' + k); if (f) f.value = [c.latitude, c.longitude, c.accuracy][i]; });
            fetch(@json(route('cashier.location')), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                body: JSON.stringify(c),
            }).then((r) => r.json()).then(function (res) {
                const d = res.data || {};
                geo.allowed = !!d.allowed;
                if (d.allowed) geoShow('success', 'Di area kantor' + (d.office ? ': ' + d.office.name : ''), 'Jarak ' + d.distance_m + ' m dari titik kantor (akurasi ±' + d.accuracy_m + ' m).');
                else geoShow(d.reason === 'low_accuracy' ? 'warning' : 'danger', 'Tidak bisa melayani dari lokasi ini', d.message || 'Lokasi ditolak.');
            }).catch(() => geoShow('warning', 'Gagal memeriksa lokasi', 'Periksa koneksi, lalu tekan Cek ulang.'));
        }, function (err) {
            geoShow('danger', 'Lokasi tidak terbaca', err.code === 1
                ? 'Izin lokasi ditolak. Klik ikon gembok di samping alamat web → Lokasi → Izinkan, lalu Cek ulang.'
                : 'Nyalakan lokasi/GPS perangkat, lalu tekan Cek ulang.');
        }, { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 });
    }
    if (geo.required) {
        document.getElementById('geo-retry')?.addEventListener('click', geoCheck);
        geoCheck();
    }

    // 2–3. Hitung total, kembalian / deposit.
    const form = document.getElementById('cashier-form');
    if (!form) return;
    const bills = Array.from(document.querySelectorAll('.pick-bill'));
    const all = document.getElementById('pick-all');
    const cash = document.getElementById('cash_received');
    const toDeposit = document.getElementById('to_deposit');
    const el = (id) => document.getElementById(id);

    function selectedTotal() {
        return bills.filter((b) => b.checked).reduce((s, b) => s + parseFloat(b.dataset.amount), 0);
    }
    function render() {
        const total = selectedTotal();
        const received = parseFloat(cash.value || '0');
        const toBills = Math.min(received, total);
        const leftover = Math.max(0, received - total);
        el('selected-total').textContent = rp(total);
        el('to-bills').textContent = rp(toBills);
        el('change').textContent = rp(toDeposit.checked ? 0 : leftover);
        el('deposit').textContent = rp(toDeposit.checked ? leftover : 0);
        el('row-deposit').classList.toggle('d-none', !toDeposit.checked);
        el('row-change').classList.toggle('d-none', toDeposit.checked);
        const short = received > 0 && received < total;
        el('partial-note').classList.toggle('d-none', !short);
        el('partial-note').textContent = short ? 'Uang kurang ' + rp(total - received) + ': tagihan terakhir akan dibayar sebagian.' : '';
        if (all) all.checked = bills.length > 0 && bills.every((b) => b.checked);
    }
    bills.forEach((b) => b.addEventListener('change', render));
    all?.addEventListener('change', () => { bills.forEach((b) => { b.checked = all.checked; }); render(); });
    cash.addEventListener('input', render);
    toDeposit.addEventListener('change', render);
    document.querySelectorAll('[data-cash]').forEach((btn) => btn.addEventListener('click', function () {
        cash.value = this.dataset.cash === 'exact' ? Math.round(selectedTotal()) : this.dataset.cash;
        render();
        cash.focus();
    }));
    form.addEventListener('submit', function (e) {
        const received = parseFloat(cash.value || '0');
        if (geo.required && !geo.allowed) { e.preventDefault(); document.getElementById('geo-status')?.scrollIntoView({ behavior: 'smooth' }); return; }
        if (!(received > 0)) { e.preventDefault(); cash.focus(); return; }
        if (!bills.some((b) => b.checked) && !toDeposit.checked) { e.preventDefault(); alert('Pilih minimal satu tagihan.'); }
    });
    render();
    cash.focus();
});
</script>
@endpush
