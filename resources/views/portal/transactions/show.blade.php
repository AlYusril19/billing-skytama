@extends('layouts.portal')

@section('title', 'Transaksi '.$online->merchant_order_id)

@section('content')

@php
    $checking = $status === 'pending' && request()->boolean('checking');
    $states = [
        'pending' => ['bx-time-five', 'warning', 'Menunggu pembayaran', 'Selesaikan pembayaran sebelum batas waktu. Status diperbarui otomatis setelah pembayaran diterima.'],
        'checking' => ['bx-loader-circle bx-spin', 'info', 'Transaksi sedang diverifikasi', 'Kami sedang memastikan pembayaran Anda ke penyedia pembayaran. Halaman ini diperbarui otomatis.'],
        'paid' => ['bx-check-circle', 'success', 'Pembayaran berhasil', 'Terima kasih. Pembayaran sudah kami terima dan tercatat.'],
        'failed' => ['bx-x-circle', 'danger', 'Pembayaran gagal', 'Tidak ada dana yang dicatat. Silakan buat pembayaran baru.'],
        'expired' => ['bx-timer', 'secondary', 'Pembayaran kedaluwarsa', 'Batas waktu pembayaran sudah lewat. Silakan buat pembayaran baru.'],
    ];
    [$icon, $color, $title, $text] = $states[$checking ? 'checking' : $status] ?? $states['pending'];
@endphp

<div class="card mb-3">
    <div class="card-body text-center">
        <div id="status-box" role="status" aria-live="polite">
            <i class="bx {{ $icon }} display-4 text-{{ $color }}" aria-hidden="true"></i>
            <h1 class="h5 mt-2 mb-1">{{ $title }}</h1>
            <p class="text-muted mb-0">{{ $text }}</p>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <dl class="row small mb-0">
            <dt class="col-5 fw-normal text-muted">No. Transaksi</dt>
            <dd class="col-7 text-end mb-1 text-break">{{ $online->merchant_order_id }}</dd>
            <dt class="col-5 fw-normal text-muted">Ref. gateway</dt>
            <dd class="col-7 text-end mb-1 text-break">{{ $online->reference ?: '-' }}</dd>
            <dt class="col-5 fw-normal text-muted">Untuk</dt>
            <dd class="col-7 text-end mb-1">{{ $online->billing ? 'Tagihan '.$online->billing->invoice_number : 'Isi saldo' }}</dd>
            <dt class="col-5 fw-normal text-muted">Nominal</dt>
            <dd class="col-7 text-end mb-1 fw-semibold">@rupiah($online->amount)</dd>
            <dt class="col-5 fw-normal text-muted">Metode</dt>
            <dd class="col-7 text-end mb-1">{{ $online->payment_code ? $online->paymentCodeLabel() : 'Dipilih saat membayar' }}</dd>
            @if($online->expires_at && $status === 'pending')
                <dt class="col-5 fw-normal text-muted">Bayar sebelum</dt>
                <dd class="col-7 text-end mb-1">{{ $online->expires_at->timezone('Asia/Jakarta')->translatedFormat('d M Y H:i') }} WIB</dd>
            @endif
            @if($online->paid_at)
                <dt class="col-5 fw-normal text-muted">Dibayar</dt>
                <dd class="col-7 text-end mb-1">{{ $online->paid_at->timezone('Asia/Jakarta')->translatedFormat('d M Y H:i') }} WIB</dd>
            @endif
            <dt class="col-5 fw-normal text-muted">Status</dt>
            <dd class="col-7 text-end mb-0"><x-status-badge type="online" :status="$status" /></dd>
        </dl>
    </div>
</div>

@if($status === 'pending' && $online->isUsable())
    <div class="card mb-3">
        <div class="card-body">
            <button type="button" id="pay-button" class="btn btn-primary btn-lg w-100" data-reference="{{ $online->reference }}">
                <i class="bx bx-credit-card me-1" aria-hidden="true"></i>Pilih Metode & Bayar
            </button>
            <p class="small text-muted text-center mt-2 mb-1">
                Pilih QRIS, Virtual Account, Alfamart / Indomaret, atau e-wallet. Instruksi pembayaran (no. VA, kode bayar, QR)
                tampil di jendela pembayaran.
            </p>
            <p class="small text-center mb-0">
                Jendela tidak muncul? <a href="{{ $online->payment_url }}" rel="noopener">Buka halaman pembayaran</a>
            </p>
        </div>
    </div>
@endif

<div class="d-grid gap-2">
    @if($online->billing)
        <a href="{{ route('portal.billings.show', $online->billing->invoice_number) }}" class="btn btn-outline-primary">Lihat tagihan & invoice</a>
    @endif
    <a href="{{ route('portal.billings.index') }}" class="btn btn-outline-secondary">Kembali ke daftar tagihan</a>
</div>

@endsection

@push('scripts')
@if($status === 'pending')
    @if($scriptUrl && $online->isUsable())
        <script src="{{ $scriptUrl }}"></script>
    @endif
    <script>
        (function () {
            // Status HANYA dibaca dari backend (callback / cek status server-to-server).
            // Event dari popup gateway dipakai sebatas memicu pengecekan ulang.
            var statusUrl = @json(route('portal.transactions.status', $online->merchant_order_id));
            var pageUrl = @json(route('portal.transactions.show', $online->merchant_order_id));
            var fast = @json($checking), timer = null, polls = 0;

            function check() {
                polls++;
                fetch(statusUrl, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                    .then(function (r) { return r.ok ? r.json() : null; })
                    .then(function (data) {
                        if (data && data.status !== 'pending') { window.location.href = pageUrl; return; }
                        schedule();
                    })
                    .catch(schedule);
            }

            function schedule() {
                clearTimeout(timer);
                if (polls > 60) return;
                timer = setTimeout(check, fast && polls < 24 ? 5000 : 20000);
            }

            function verifying() {
                fast = true; polls = 0;
                if (window.location.search.indexOf('checking=1') === -1) { window.location.href = pageUrl + '?checking=1'; return; }
                check();
            }

            var button = document.getElementById('pay-button');
            if (button) {
                button.addEventListener('click', function () {
                    if (typeof checkout === 'undefined' || !checkout.process) {
                        window.location.href = @json($online->payment_url);
                        return;
                    }
                    checkout.process(button.dataset.reference, {
                        defaultLanguage: 'id',
                        successEvent: verifying,
                        pendingEvent: function () { fast = true; polls = 0; check(); },
                        errorEvent: function () { check(); },
                        closeEvent: function () { check(); }
                    });
                });
            }

            schedule();
        })();
    </script>
@endif
@endpush
