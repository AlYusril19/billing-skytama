@extends('layouts.app')

@section('title', 'Desain Struk 58mm')

@push('styles')
<style>
    .rd-paper { background: #fff; box-shadow: 0 2px 12px rgba(0,0,0,.15); padding: 14px 10px 24px; display: inline-block; }
    .rd-paper canvas { width: 288px; image-rendering: pixelated; display: block; }
    .rd-sticky { position: sticky; top: 80px; }
    .rd-logo { max-width: 100%; max-height: 120px; image-rendering: pixelated; background: #fff; border: 1px dashed #c7c8cf; padding: 4px; }
</style>
@endpush

@section('content')

<x-page-header title="Desain Struk 58mm" subtitle="Satu desain untuk struk thermal APK (kolektif & kasir) dan struk 58mm di web. Pratinjau = hasil cetak printer (32 karakter per baris).">
    <x-slot:actions>
        <a href="{{ route('configurations.index') }}" class="btn btn-outline-secondary">Konfigurasi</a>
    </x-slot:actions>
</x-page-header>

<form action="{{ route('configurations.receipt.update') }}" method="POST" enctype="multipart/form-data" id="rd-form" class="row g-4">
    @csrf
    @method('PUT')

    <div class="col-lg-7">
        @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

        <div class="card mb-3">
            <div class="card-header"><h2 class="h6 mb-0">Kop & logo</h2></div>
            <div class="card-body">
                <div class="row g-3 align-items-start">
                    <div class="col-sm-5">
                        @if($design['logo_preview'])
                            <img src="{{ $design['logo_preview'] }}" alt="Logo hitam-putih untuk printer" class="rd-logo mb-2">
                            <div class="form-check"><input class="form-check-input" type="checkbox" name="remove_logo" value="1" id="remove_logo"><label class="form-check-label small" for="remove_logo">Hapus logo</label></div>
                        @else
                            <div class="small text-muted mb-2">Belum ada logo.</div>
                        @endif
                    </div>
                    <div class="col-sm-7">
                        <label for="logo" class="form-label">Unggah logo (PNG/JPG, maks 2 MB)</label>
                        <input type="file" name="logo" id="logo" accept="image/png,image/jpeg,image/webp" class="form-control">
                        <div class="form-text">Diubah otomatis menjadi hitam-putih untuk printer thermal. Logo dengan latar putih/transparan & garis tegas hasilnya paling bagus.</div>
                        <div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" name="logo_enabled" value="1" id="logo_enabled" @checked(old('logo_enabled', $design['logo_enabled']))><label class="form-check-label" for="logo_enabled">Cetak logo</label></div>
                        <div class="row g-2 mt-1">
                            <div class="col-6">
                                <label class="form-label small" for="logo_width">Lebar logo</label>
                                <select name="logo_width" id="logo_width" class="form-select form-select-sm">
                                    @foreach(['small' => 'Kecil', 'medium' => 'Sedang', 'large' => 'Besar'] as $k => $v)<option value="{{ $k }}" @selected(old('logo_width', $design['logo_width']) === $k)>{{ $v }}</option>@endforeach
                                </select>
                            </div>
                            <div class="col-6 d-flex align-items-end">
                                <div class="form-check"><input class="form-check-input" type="checkbox" name="logo_dither" value="1" id="logo_dither" @checked(old('logo_dither', $design['logo_dither']))><label class="form-check-label small" for="logo_dither">Mode foto (gradasi)</label></div>
                            </div>
                        </div>
                    </div>
                </div>
                <hr>
                <div class="row g-3">
                    <div class="col-sm-8">
                        <label for="shop_name" class="form-label">Nama usaha</label>
                        <input name="shop_name" id="shop_name" class="form-control" maxlength="64" required value="{{ old('shop_name', $design['shop_name']) }}" data-rd>
                    </div>
                    <div class="col-sm-4">
                        <label for="shop_name_style" class="form-label">Ukuran</label>
                        <select name="shop_name_style" id="shop_name_style" class="form-select" data-rd>
                            <option value="large" @selected(old('shop_name_style', $design['shop_name_style']) === 'large')>Besar</option>
                            <option value="normal" @selected(old('shop_name_style', $design['shop_name_style']) === 'normal')>Normal</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label for="header_lines" class="form-label">Baris kop (maks. 6 baris)</label>
                        <textarea name="header_lines" id="header_lines" rows="3" class="form-control" placeholder="Alamat&#10;Telp/WA 08xx&#10;Slogan / NPWP" data-rd>{{ old('header_lines', $design['header_lines']) }}</textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><h2 class="h6 mb-0">Judul & label</h2></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-sm-6">
                        <label for="title" class="form-label">Judul struk</label>
                        <input name="title" id="title" class="form-control" maxlength="32" required value="{{ old('title', $design['title']) }}" data-rd>
                    </div>
                    <div class="col-sm-3">
                        <label for="title_style" class="form-label">Gaya judul</label>
                        <select name="title_style" id="title_style" class="form-select" data-rd>
                            @foreach(['inverted' => 'Blok hitam', 'large' => 'Huruf besar', 'bold' => 'Tebal'] as $k => $v)<option value="{{ $k }}" @selected(old('title_style', $design['title_style']) === $k)>{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-sm-3">
                        <label for="total_style" class="form-label">Gaya total</label>
                        <select name="total_style" id="total_style" class="form-select" data-rd>
                            <option value="large" @selected(old('total_style', $design['total_style']) === 'large')>Besar</option>
                            <option value="bold" @selected(old('total_style', $design['total_style']) === 'bold')>Tebal</option>
                        </select>
                    </div>
                    <div class="col-sm-6">
                        <label for="separator" class="form-label">Garis pemisah</label>
                        <select name="separator" id="separator" class="form-select" data-rd>
                            @foreach($separators as $k => $v)<option value="{{ $k }}" @selected(old('separator', $design['separator']) === $k)>{{ $v }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <div class="row g-2 mt-2">
                    @foreach($labelDefaults as $key => $default)
                        <div class="col-6 col-md-4">
                            <label for="label-{{ $key }}" class="form-label small mb-0">{{ $default }}</label>
                            <input name="labels[{{ $key }}]" id="label-{{ $key }}" class="form-control form-control-sm" maxlength="24" value="{{ old('labels.'.$key, $design['labels'][$key] ?? $default) }}" placeholder="{{ $default }}" data-rd data-label="{{ $key }}">
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><h2 class="h6 mb-0">Teks penutup</h2></div>
            <div class="card-body">
                <label for="footer_lines" class="form-label">Baris penutup (maks. 6 baris)</label>
                <textarea name="footer_lines" id="footer_lines" rows="3" class="form-control" placeholder="Terima kasih&#10;CS/WA 08xx&#10;Rek. BCA 123 a.n. ..." data-rd>{{ old('footer_lines', $design['footer_lines']) }}</textarea>
                <label for="footer_provisional" class="form-label mt-3">Catatan kwitansi sementara (kolektif, sebelum disahkan)</label>
                <input name="footer_provisional" id="footer_provisional" class="form-control" maxlength="160" value="{{ old('footer_provisional', $design['footer_provisional']) }}" data-rd>
            </div>
        </div>

        <button class="btn btn-primary btn-lg"><i class="bx bx-save me-1"></i>Simpan desain</button>
        @if($design['updated_at'])<span class="small text-muted ms-2">Terakhir diubah {{ \Carbon\Carbon::parse($design['updated_at'])->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} · versi {{ $design['version'] }}</span>@endif
    </div>

    <div class="col-lg-5">
        <div class="rd-sticky text-center">
            <div class="btn-group mb-3" role="group" aria-label="Contoh struk">
                <input type="radio" class="btn-check" name="rd-sample" id="rd-s-kasir" value="kasir" checked><label class="btn btn-outline-primary btn-sm" for="rd-s-kasir">Kasir</label>
                <input type="radio" class="btn-check" name="rd-sample" id="rd-s-kolektif" value="kolektif"><label class="btn btn-outline-primary btn-sm" for="rd-s-kolektif">Kolektif (offline)</label>
                <input type="radio" class="btn-check" name="rd-sample" id="rd-s-tes" value="tes"><label class="btn btn-outline-primary btn-sm" for="rd-s-tes">Tes cetak</label>
            </div>
            <div class="rd-paper"><canvas id="rd-canvas" aria-label="Pratinjau struk 58mm"></canvas></div>
            <p class="small text-muted mt-2">Pratinjau memakai data contoh. Logo baru tampil di pratinjau setelah disimpan.</p>
        </div>
    </div>
</form>

@push('scripts')
<script src="{{ asset('assets/js/kolektif/escpos.js') }}"></script>
<script>
(function () {
    var saved = @json(collect($design)->except(['logo_preview', 'logo_path'])->all());
    var company = @json($company);
    var form = document.getElementById('rd-form');
    var canvas = document.getElementById('rd-canvas');
    var iso = function (minAgo) { return new Date(Date.now() - minAgo * 60000).toISOString(); };

    function currentDesign() {
        var d = Object.assign({}, saved);
        form.querySelectorAll('[data-rd]').forEach(function (el) {
            if (el.dataset.label) { d.labels = Object.assign({}, d.labels); d.labels[el.dataset.label] = el.value || el.placeholder; }
            else d[el.name] = el.value;
        });
        d.logo_enabled = document.getElementById('logo_enabled').checked && !(document.getElementById('remove_logo') || {}).checked;
        return d;
    }

    function draw() {
        var d = currentDesign(), kind = form.querySelector('input[name="rd-sample"]:checked').value, bytes;
        if (kind === 'kasir') {
            bytes = KolektifEscPos.cashierReceipt({ design: d, company: company, receipt: {
                receipt_number: 'KWK-261204-0007', received_at: iso(5), cashier: 'Ratna', paid_off: true, notes: null,
                customer: { customer_code: 'CUS000123', name: 'Siti Aisyah', alias: 'Ica', village: 'Kalikatir' },
                items: [{ period: 'November 2026', invoice_number: 'INV/2611/0123', amount: 150000, paid_off: true, outstanding_after: 0 }],
                total_paid: 150000, deposit_amount: 0, cash_received: 200000, change_amount: 50000, unpaid_after: { count: 0, total: 0 },
            } });
        } else if (kind === 'kolektif') {
            bytes = KolektifEscPos.receipt({ design: d, company: company, methods: { cash: 'Tunai' }, item: {
                recordedAt: iso(30), customerName: 'Agus Salim', payload: { amount: 100000, payment_method: 'cash', client_receipt_code: 'KS4-261204-7QX4', reason: 'Sisanya tanggal 10' },
                printInfo: { customerCode: 'CUS000008', period: 'BP202612', invoices: ['INV/2612/0008'], availableBefore: 150000, collector: 'Rafinta',
                    unpaidAfter: [{ period: '2026-12-01', invoice: 'INV/2612/0008', amount: 50000, due: '2026-12-10' }] },
                result: {},
            } });
        } else {
            bytes = KolektifEscPos.testPage(company, d);
        }
        KolektifEscPos.render(bytes, canvas);
    }

    form.addEventListener('input', draw);
    form.addEventListener('change', draw);
    draw();
})();
</script>
@endpush

@endsection
