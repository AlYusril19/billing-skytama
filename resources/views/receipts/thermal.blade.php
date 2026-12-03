{{--
    Kwitansi printer thermal 58mm (area cetak ±48mm). Dipakai loket kasir & admin.
    Variabel: $company, $number, $date, $customer, $items (list), $total, $deposit, $cash, $change,
              $method, $paidOff, $staff, $staffRole, $reprint, $printMode, $remaining, $backUrl, $reprintUrl, $newUrl.
    Mode cetak ($printMode) hanya lewat ReceiptPrintGuard; dialog cetak terbuka sekali per pembukaan halaman.
    Mode lihat: kertas tidak ikut tercetak, tombol Cetak Ulang melewati batas 3x / hari transaksi.
--}}
@php
    $rp = fn ($v) => 'Rp'.number_format((float) $v, 0, ',', '.');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kwitansi {{ $number }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef0f3; font-family: "Segoe UI", Roboto, Arial, sans-serif; color: #000; }
        .bar { display: flex; gap: 8px; justify-content: center; flex-wrap: wrap; padding: 14px 12px 4px; }
        .bar a, .bar button { padding: 10px 16px; border-radius: 8px; border: 1px solid #696cff; font-family: inherit; font-size: 14px; font-weight: 600; line-height: 1; text-decoration: none; cursor: pointer; background: #fff; color: #696cff; }
        .bar .primary { background: #696cff; color: #fff; }
        .hint { text-align: center; font-size: 12px; color: #6b7280; margin: 4px 12px 0; }
        /* Pratinjau di layar = ukuran kertas sebenarnya. */
        .paper { width: 58mm; margin: 12px auto 24px; background: #fff; padding: 3mm 5mm 6mm; box-shadow: 0 2px 10px rgba(0,0,0,.12); }
        .r { font-size: 11px; line-height: 1.35; }
        .c { text-align: center; }
        .b { font-weight: 700; }
        .big { font-size: 13px; }
        .sm { font-size: 9.5px; }
        .hr { border: 0; border-top: 1px dashed #000; margin: 5px 0; }
        .row { display: flex; justify-content: space-between; gap: 4px; }
        .row > :last-child { text-align: right; white-space: nowrap; }
        .item { margin: 3px 0; }
        .stamp { border: 1px solid #000; text-align: center; font-weight: 700; padding: 2px; margin: 6px 0 2px; letter-spacing: .08em; }
        .reprint { border: 1px dashed #000; text-align: center; font-size: 9.5px; font-weight: 700; padding: 2px; margin: 3px 0; }
        .sign { margin-top: 10px; text-align: center; }
        .sign .space { height: 26px; }
        .bar .disabled { opacity: .5; pointer-events: none; }
        .noprint-msg { display: none; }
        @media print {
            body.no-print .paper { display: none !important; }
            body.no-print .noprint-msg { display: block; font: 12px sans-serif; padding: 4mm; }
            @page { size: 58mm auto; margin: 0; }
            body { background: #fff; }
            .bar, .hint { display: none !important; }
            .paper { width: 58mm; margin: 0; padding: 2mm 5mm 8mm; box-shadow: none; }
        }
    </style>
</head>
<body class="{{ $printMode ? '' : 'no-print' }}">
    <div class="bar">
        @if($backUrl)<a href="{{ $backUrl }}">Kembali</a>@endif
        @if($printMode)
            <button type="button" class="primary" id="print-btn" onclick="window.print()">Cetak</button>
        @else
            <a href="{{ $reprintUrl }}" class="primary">Cetak Ulang</a>
        @endif
        @if($newUrl)<a href="{{ $newUrl }}" class="{{ $printMode ? 'primary' : '' }}" id="new-transaction">Transaksi Baru</a>@endif
    </div>
    @if($printMode)
        <p class="hint">@if($reprint)Cetak ulang ke-{{ $reprint['count'] }}.@else Transaksi tersimpan.@endif Jendela cetak terbuka otomatis dan <strong>hanya bisa dipakai sekali</strong>.</p>
    @else
        <p class="hint">Mode lihat. Untuk mencetak lagi klik <strong>Cetak Ulang</strong>@if($remaining !== PHP_INT_MAX) (sisa {{ $remaining }}x hari ini; lebih dari itu perlu persetujuan admin)@endif.</p>
    @endif
    <p class="noprint-msg">Kwitansi ini tidak dapat dicetak dari mode lihat. Gunakan tombol Cetak Ulang.</p>

    <main class="paper r" aria-label="Kwitansi {{ $number }}">
        <div class="c b big">{{ strtoupper($company['name'] ?? 'SKYTAMA') }}</div>
        @if($company['address'] ?? null)<div class="c sm">{{ $company['address'] }}</div>@endif
        @if($company['phone'] ?? null)<div class="c sm">Telp/WA {{ $company['phone'] }}</div>@endif
        <hr class="hr">
        <div class="c b">KWITANSI PEMBAYARAN</div>
        <div class="c sm">No. {{ $number }}</div>
        @if($reprint)<div class="reprint">CETAK ULANG ke-{{ $reprint['count'] }}<br>{{ $reprint['at']->format('d/m/Y H:i') }} · {{ $reprint['by'] }}</div>@endif
        <hr class="hr">

        <div class="row"><span>Tanggal</span><span>{{ $date->format('d/m/Y H:i') }}</span></div>
        <div class="row"><span>Pelanggan</span><span>{{ $customer?->customer_code }}</span></div>
        <div class="b">{{ $customer?->name }}</div>
        @if($customer?->alias)<div class="sm">({{ $customer->alias }})</div>@endif
        <div class="row"><span>Cara bayar</span><span>{{ $method }}</span></div>
        <hr class="hr">

        @foreach($items as $item)
            <div class="item">
                <div>Internet {{ $item['period'] ?? '' }}</div>
                <div class="row sm"><span>{{ $item['invoice_number'] }}</span><span class="b" style="font-size:11px">{{ $rp($item['amount']) }}</span></div>
                @if(! ($item['paid_off'] ?? true))<div class="sm">Sisa tagihan {{ $rp($item['outstanding_after']) }}</div>@endif
            </div>
        @endforeach
        @if($deposit > 0)
            <div class="item row"><span>Titipan (deposit)</span><span class="b">{{ $rp($deposit) }}</span></div>
        @endif
        <hr class="hr">

        <div class="row b big"><span>TOTAL</span><span>{{ $rp($total + $deposit) }}</span></div>
        @if($cash !== null)
            <div class="row"><span>Tunai</span><span>{{ $rp($cash) }}</span></div>
            <div class="row"><span>Kembali</span><span>{{ $rp($change) }}</span></div>
        @endif
        <div class="sm" style="margin-top:3px"><em>{{ ucfirst(trim(\App\Support\Terbilang::rupiah($total + $deposit))) }}</em></div>

        <div class="stamp">{{ $paidOff ? 'LUNAS' : 'BAYAR SEBAGIAN' }}</div>

        @include('receipts.partials.unpaid-thermal', ['unpaid' => $unpaid ?? null, 'rp' => $rp])

        <div class="sign sm">
            Diterima oleh,
            <div class="space"></div>
            <div class="b" style="font-size:11px">{{ $staff ?? '-' }}</div>
            {{ $staffRole }} {{ $company['short_name'] ?? '' }}
        </div>
        <hr class="hr">
        <div class="c sm">Terima kasih. Simpan kwitansi ini<br>sebagai bukti pembayaran yang sah.</div>
    </main>

    <script>
        (function () {
            var printMode = @json((bool) $printMode);
            if (!printMode) { document.body.classList.add('no-print'); return; }
            var done = false;
            window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 250); });
            // Satu kali cetak per pembukaan: setelah dialog ditutup, cetak berikutnya lewat Cetak Ulang.
            window.addEventListener('afterprint', function () {
                if (done) return;
                done = true;
                document.body.classList.add('no-print');
                var btn = document.getElementById('print-btn');
                if (btn) { btn.classList.add('disabled'); btn.textContent = 'Sudah dicetak'; btn.disabled = true; }
                document.getElementById('new-transaction')?.focus();
            });
        })();
    </script>
</body>
</html>
