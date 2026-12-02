@php
    $customer = $visit->assignment?->customer;
    $receipts = $visit->receipts->sortBy('id');
    $total = (float) $receipts->sum('amount');
    $first = $receipts->first();
    $paidOff = $visit->status === 'collected';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kwitansi {{ $visit->receipt_number }}</title>
    <style>
        :root { --ink: #1f2937; --muted: #6b7280; --line: #d1d5db; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f3f4f6; font-family: "Segoe UI", Roboto, Arial, sans-serif; color: var(--ink); font-size: 14px; }
        .actions { max-width: 420px; margin: 16px auto 0; display: flex; gap: 8px; padding: 0 12px; }
        .actions a, .actions button { flex: 1; text-align: center; padding: 12px; border-radius: 10px; border: 1px solid #696cff; font-size: 15px; font-weight: 600; text-decoration: none; cursor: pointer; }
        .actions button { background: #696cff; color: #fff; }
        .actions a { background: #fff; color: #696cff; }
        .flash { max-width: 420px; margin: 12px auto 0; padding: 10px 12px; background: #e8fadf; color: #2f6c16; border-radius: 10px; font-size: 13px; }
        .receipt { max-width: 420px; margin: 12px auto 24px; background: #fff; padding: 20px 18px; border-radius: 12px; box-shadow: 0 4px 16px rgba(0,0,0,.06); }
        .head { text-align: center; border-bottom: 2px dashed var(--line); padding-bottom: 12px; }
        .head .name { font-size: 17px; font-weight: 800; letter-spacing: .02em; }
        .head .small { color: var(--muted); font-size: 12px; }
        .title { text-align: center; font-weight: 800; letter-spacing: .12em; margin: 14px 0 4px; }
        .reprint { text-align: center; font-size: 11px; font-weight: 700; letter-spacing: .06em; border: 1px dashed var(--ink); border-radius: 6px; padding: 3px 6px; margin: 4px auto 6px; width: fit-content; }
        .no { text-align: center; color: var(--muted); font-size: 12px; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; }
        .meta td { padding: 3px 0; vertical-align: top; }
        .meta td:first-child { color: var(--muted); width: 38%; }
        .items { margin-top: 10px; border-top: 1px solid var(--line); }
        .items td { padding: 6px 0; border-bottom: 1px dotted var(--line); }
        .items td:last-child { text-align: right; white-space: nowrap; }
        .total { display: flex; justify-content: space-between; font-size: 17px; font-weight: 800; padding: 10px 0 4px; }
        .words { font-style: italic; color: var(--muted); font-size: 12px; }
        .status { margin-top: 10px; padding: 8px; border-radius: 8px; text-align: center; font-weight: 700; background: {{ $paidOff ? '#e8fadf' : '#fff2d6' }}; color: {{ $paidOff ? '#2f6c16' : '#8a5a00' }}; }
        .sign { display: flex; justify-content: flex-end; margin-top: 18px; }
        .sign div { text-align: center; min-width: 55%; }
        .sign .space { height: 48px; }
        .sign .who { font-weight: 700; border-top: 1px solid var(--ink); padding-top: 4px; }
        .note { margin-top: 14px; font-size: 11px; color: var(--muted); text-align: center; }
        @media print {
            @page { margin: 4mm; size: auto; }
            body { background: #fff; }
            .actions, .flash, .hint { display: none !important; }
            body.no-print .receipt { display: none !important; }
            body.no-print .noprint-msg { display: block !important; padding: 4mm; }
            .receipt { box-shadow: none; margin: 0 auto; border-radius: 0; padding: 0; max-width: 100%; }
        }
    </style>
</head>
<body class="{{ $printMode ? '' : 'no-print' }}">
    <div class="actions">
        <a href="{{ $backUrl }}">Kembali</a>
        @if($printMode)
            <button type="button" id="print-btn" onclick="window.print()">Cetak Kwitansi</button>
        @else
            <a href="{{ route('collection.kwitansi', ['visit' => $visit, 'ulang' => 1]) }}" style="background:#696cff;color:#fff">Cetak Ulang</a>
        @endif
    </div>
    <p class="hint" style="text-align:center;font-size:12px;color:#6b7280;margin:0 12px 8px">
        @if($printMode)
            Jendela cetak hanya bisa dipakai <strong>sekali</strong>.
        @else
            Mode lihat.@if($remaining !== PHP_INT_MAX) Sisa cetak ulang hari ini: {{ $remaining }}x; lebih dari itu perlu persetujuan admin.@endif
        @endif
    </p>
    <p class="noprint-msg" style="display:none">Kwitansi ini tidak dapat dicetak dari mode lihat. Gunakan tombol Cetak Ulang.</p>
    @if(session('success'))<div class="flash">{{ session('success') }}</div>@endif

    <main class="receipt">
        <div class="head">
            <div class="name">{{ strtoupper($company['name'] ?? 'SKYTAMA') }}</div>
            @if($company['address'])<div class="small">{{ $company['address'] }}</div>@endif
            @if($company['phone'])<div class="small">Telp/WA {{ $company['phone'] }}</div>@endif
        </div>

        <div class="title">KWITANSI</div>
        @if($reprint ?? null)
            <div class="reprint">CETAK ULANG ke-{{ $reprint['count'] }} · {{ $reprint['at']->format('d/m/Y H:i') }} · {{ $reprint['by'] }}</div>
        @endif
        <div class="no">No. {{ $visit->receipt_number }}@if($visit->client_receipt_code)<br><small>Kwitansi lapangan {{ $visit->client_receipt_code }}</small>@endif</div>

        <table class="meta">
            <tr><td>Tanggal</td><td>{{ $first?->received_at?->translatedFormat('d F Y') ?? $visit->visited_at->translatedFormat('d F Y') }}</td></tr>
            <tr><td>Telah terima dari</td><td><strong>{{ $customer?->displayName() }}</strong><br><span class="small">{{ $customer?->customer_code }}</span></td></tr>
            @if($customer?->address)<tr><td>Alamat</td><td>{{ $customer->address }}</td></tr>@endif
            <tr><td>Cara bayar</td><td>{{ \App\Models\CollectionReceipt::METHODS[$first?->payment_method] ?? '-' }}@if($first?->sender_bank) · {{ \App\Support\Banks::label($first->sender_bank, $first->sender_bank_name) }}@endif</td></tr>
        </table>

        <table class="items">
            @foreach($receipts as $r)
                <tr>
                    <td>Tagihan internet {{ $r->billing?->invoice_number }}<br>
                        <span class="small" style="color:var(--muted)">{{ $r->billing?->period_start?->format('d/m/Y') }} – {{ $r->billing?->period_end?->format('d/m/Y') }}</span></td>
                    <td>Rp{{ number_format((float) $r->amount, 0, ',', '.') }}</td>
                </tr>
            @endforeach
        </table>

        <div class="total"><span>Total</span><span>Rp{{ number_format($total, 0, ',', '.') }}</span></div>
        <div class="words">Terbilang: {{ \App\Support\Terbilang::rupiah($total) }}</div>

        <div class="status">{{ $paidOff ? 'LUNAS' : 'PEMBAYARAN SEBAGIAN' }}</div>
        @if(! $paidOff && $visit->reason)<div class="note" style="text-align:left">Keterangan: {{ $visit->reason }}</div>@endif

        <div class="sign">
            <div>
                <div class="small">Diterima oleh,</div>
                <div class="space"></div>
                <div class="who">{{ $visit->collector?->name }}</div>
                <div class="small">Petugas Kolektif {{ $company['short_name'] ?? '' }}</div>
            </div>
        </div>

        <div class="note">
            Uang diterima oleh petugas kolektif di atas dan akan disetorkan ke kantor.
            Simpan kwitansi ini sebagai bukti pembayaran.
        </div>
    </main>

    @if($printMode)
    <script>
        (function () {
            var done = false;
            window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });
            window.addEventListener('afterprint', function () {
                if (done) return;
                done = true;
                document.body.classList.add('no-print');
                var btn = document.getElementById('print-btn');
                if (btn) { btn.disabled = true; btn.textContent = 'Sudah dicetak'; btn.style.opacity = '.5'; }
            });
        })();
    </script>
    @endif
</body>
</html>
