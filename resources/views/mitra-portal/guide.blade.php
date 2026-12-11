@extends('layouts.app')

@section('title', 'Panduan Portal Mitra')

@push('styles')
<style>
    .mg { --mg-ink: #2f3349; --mg-muted: #6f7489; --mg-line: #e4e6f0; --mg-pay: #696cff; --mg-info: #8592a3; --mg-cash: #12a37b; --mg-wait: #e8a33a; color: var(--mg-ink); }
    .mg h2 { font-size: 1.35rem; font-weight: 600; margin-bottom: .35rem; }
    .mg .mg-lead { color: var(--mg-muted); max-width: 62ch; margin-bottom: 1.5rem; }
    .mg section { margin-bottom: 3rem; }

    /* Pembuka */
    .mg-hero { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); gap: 2rem; align-items: center;
        background: #fff; border-radius: 1rem; padding: 2rem 2.25rem; border: 1px solid var(--mg-line); }
    .mg-hero h1 { font-size: 1.9rem; font-weight: 700; line-height: 1.2; margin-bottom: .75rem; }
    .mg-hero p { color: var(--mg-muted); max-width: 52ch; margin-bottom: 0; }
    .mg-quick { display: grid; gap: .6rem; }
    .mg-quick a { display: flex; gap: .85rem; align-items: center; padding: .8rem 1rem; border-radius: .75rem;
        border: 1px solid var(--mg-line); color: var(--mg-ink); background: #fafbff; }
    .mg-quick a:hover, .mg-quick a:focus-visible { border-color: var(--mg-pay); background: #f3f3ff; }
    .mg-quick i { font-size: 1.4rem; color: var(--mg-pay); }
    .mg-quick small { display: block; color: var(--mg-muted); }

    /* Peta menu */
    .mg-menu { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 1px; background: var(--mg-line);
        border: 1px solid var(--mg-line); border-radius: .9rem; overflow: hidden; }
    .mg-menu a { background: #fff; padding: 1.1rem 1rem; color: var(--mg-ink); }
    .mg-menu a:hover, .mg-menu a:focus-visible { background: #f7f7ff; }
    .mg-menu i { font-size: 1.5rem; color: var(--mg-pay); display: block; margin-bottom: .5rem; }
    .mg-menu strong { display: block; margin-bottom: .2rem; }
    .mg-menu span { font-size: .85rem; color: var(--mg-muted); }

    /* Struk: invoice 1 − invoice 2 = cashback */
    .mg-receipts { display: grid; grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr); gap: 1rem; align-items: stretch; }
    .mg-receipt { background: #fff; border-radius: .9rem; padding: 1.25rem 1.4rem 1.4rem; border: 1px solid var(--mg-line); position: relative; }
    .mg-receipt::after { content: ""; position: absolute; left: 12px; right: 12px; bottom: -7px; height: 14px;
        background: radial-gradient(circle at 7px 0, transparent 6px, #fff 6.5px) repeat-x; background-size: 14px 14px; }
    .mg-receipt.is-pay { border-top: 5px solid var(--mg-pay); }
    .mg-receipt.is-info { border-top: 5px dashed var(--mg-info); background: #fcfcfd; }
    .mg-receipt h3 { font-size: 1rem; font-weight: 600; margin-bottom: .15rem; }
    .mg-receipt .mg-tag { font-size: .8rem; color: var(--mg-muted); margin-bottom: 1rem; }
    .mg-row { display: flex; justify-content: space-between; gap: 1rem; padding: .35rem 0; font-size: .92rem; border-bottom: 1px dotted var(--mg-line); }
    .mg-row span:last-child { font-variant-numeric: tabular-nums; white-space: nowrap; }
    .mg-total { display: flex; justify-content: space-between; margin-top: .75rem; font-weight: 700; font-size: 1.1rem; font-variant-numeric: tabular-nums; }
    .mg-minus { align-self: center; font-size: 2.2rem; font-weight: 300; color: var(--mg-muted); }
    .mg-result { margin-top: 1.6rem; display: flex; flex-wrap: wrap; align-items: center; gap: 1rem 1.5rem; padding: 1.1rem 1.4rem;
        border-radius: .9rem; background: #e9f8f3; border: 1px solid #bfe9da; }
    .mg-result .mg-amount { font-size: 1.9rem; font-weight: 700; color: var(--mg-cash); font-variant-numeric: tabular-nums; line-height: 1; }
    .mg-result p { margin: 0; color: #2c5d4f; max-width: 56ch; }

    /* Langkah bayar */
    .mg-steps { list-style: none; padding: 0; margin: 0; counter-reset: step; position: relative; }
    .mg-steps > li { position: relative; padding: 0 0 1.6rem 3.4rem; counter-increment: step; }
    .mg-steps > li::before { content: counter(step); position: absolute; left: 0; top: -.15rem; width: 2.3rem; height: 2.3rem; border-radius: 50%;
        display: grid; place-items: center; font-weight: 700; color: #fff; background: var(--mg-pay); }
    .mg-steps > li:not(:last-child)::after { content: ""; position: absolute; left: 1.12rem; top: 2.3rem; bottom: .2rem; width: 2px; background: var(--mg-line); }
    .mg-steps strong { display: block; margin-bottom: .2rem; }
    .mg-steps p { color: var(--mg-muted); margin-bottom: .4rem; max-width: 60ch; }
    .mg-fields { display: flex; flex-wrap: wrap; gap: .4rem; }
    .mg-fields span { font-size: .8rem; padding: .2rem .6rem; border-radius: 1rem; background: #f1f1ff; color: #4b4dbf; }
    .mg-outcome { display: grid; grid-template-columns: 1fr 1fr; gap: .75rem; max-width: 640px; }
    .mg-outcome div { border-radius: .7rem; padding: .7rem .9rem; font-size: .9rem; }
    .mg-outcome .ok { background: #e9f8f3; color: #1f6b55; }
    .mg-outcome .no { background: #fdeeee; color: #a33a3a; }
    .mg-bank { background: #fff; border: 1px solid var(--mg-line); border-radius: .9rem; padding: 1.25rem 1.4rem; }
    .mg-bank .num { font-size: 1.25rem; font-weight: 600; letter-spacing: .03em; font-variant-numeric: tabular-nums; }

    /* Pertanyaan tagihan */
    .mg-chat { background: #fff; border: 1px solid var(--mg-line); border-radius: .9rem; padding: 1.25rem; display: grid; gap: .75rem; }
    .mg-bubble { max-width: 80%; padding: .7rem .95rem; border-radius: 1rem; font-size: .92rem; }
    .mg-bubble small { display: block; font-size: .75rem; opacity: .75; margin-bottom: .15rem; }
    .mg-bubble.me { justify-self: end; background: var(--mg-pay); color: #fff; border-bottom-right-radius: .25rem; }
    .mg-bubble.them { background: #f2f3f7; border-bottom-left-radius: .25rem; }

    .mg-faq details { border-bottom: 1px solid var(--mg-line); padding: .85rem 0; }
    .mg-faq summary { font-weight: 600; cursor: pointer; }
    .mg-faq details p { color: var(--mg-muted); margin: .5rem 0 0; max-width: 70ch; }

    @media (max-width: 991.98px) {
        .mg-hero { grid-template-columns: 1fr; padding: 1.5rem; }
        .mg-menu { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .mg-receipts { grid-template-columns: 1fr; }
        .mg-minus { justify-self: center; line-height: 1; }
    }
    @media (max-width: 575.98px) { .mg-outcome { grid-template-columns: 1fr; } .mg-hero h1 { font-size: 1.5rem; } }
</style>
@endpush

@section('content')
<div class="mg">

    <section class="mg-hero" aria-labelledby="mg-title">
        <div>
            <h1 id="mg-title">Panduan portal mitra</h1>
            <p>Portal mitra menyediakan informasi tagihan bulanan, konfirmasi pembayaran transfer, layanan pertanyaan tagihan bersama tim billing SKYTAMA, serta pemantauan cashback. Semua data yang tampil hanya milik {{ $service?->customer?->name ?? 'mitra Anda' }}.</p>
        </div>
        <nav class="mg-quick" aria-label="Pintasan">
            <a href="{{ route('mitra-portal.index') }}"><i class="bx bx-receipt" aria-hidden="true"></i><span>Pembayaran tagihan<small>Tagihan yang belum dibayar ada di Dashboard</small></span></a>
            <a href="{{ route('mitra-portal.discussions') }}"><i class="bx bx-support" aria-hidden="true"></i><span>Pertanyaan tagihan<small>Klarifikasi tagihan bersama tim billing</small></span></a>
            <a href="{{ route('mitra-portal.shares') }}"><i class="bx bx-wallet" aria-hidden="true"></i><span>Informasi cashback<small>Nominal dan jadwal pencairan</small></span></a>
        </nav>
    </section>

    <section aria-labelledby="mg-menu">
        <h2 id="mg-menu">Isi tiap menu</h2>
        <p class="mg-lead">Seluruh layanan portal tersedia di menu samping kiri.</p>
        <div class="mg-menu">
            <a href="{{ route('mitra-portal.index') }}"><i class="bx bx-home-circle" aria-hidden="true"></i><strong>Dashboard</strong><span>Tagihan belum dibayar, jatuh tempo, rekening SKYTAMA, status koneksi.</span></a>
            <a href="{{ route('mitra-portal.billings.index') }}"><i class="bx bx-receipt" aria-hidden="true"></i><strong>Tagihan</strong><span>Seluruh invoice per bulan pemakaian, cetak invoice, dan pembayaran.</span></a>
            <a href="{{ route('mitra-portal.discussions') }}"><i class="bx bx-support" aria-hidden="true"></i><strong>Pertanyaan Tagihan</strong><span>Riwayat pertanyaan dan tanggapan tim billing untuk setiap invoice.</span></a>
            <a href="{{ route('mitra-portal.shares') }}"><i class="bx bx-wallet" aria-hidden="true"></i><strong>Cashback</strong><span>Cashback setiap bulan beserta status pencairannya.</span></a>
            <a href="{{ route('mitra-portal.guide') }}" aria-current="page"><i class="bx bx-book-open" aria-hidden="true"></i><strong>Panduan</strong><span>Halaman ini.</span></a>
        </div>
    </section>

    <section aria-labelledby="mg-read">
        <h2 id="mg-read">Cara membaca tagihan</h2>
        <p class="mg-lead">Penagihan bersifat pascabayar: pemakaian satu bulan ditagihkan setelah bulan tersebut berakhir. Contohnya, pemakaian November ditagihkan pada awal Desember. Setiap invoice memuat dua perhitungan, dan hanya Invoice 1 yang dibayarkan.</p>

        <div class="mg-receipts">
            <div class="mg-receipt is-pay">
                <h3>Invoice 1, tagihan yang dibayar</h3>
                <p class="mg-tag">Contoh pemakaian November 2026</p>
                <div class="mg-row"><span>Pokok tagihan</span><span>Rp 10.000.000</span></div>
                <div class="mg-row"><span>Biaya admin & BHP USO</span><span>Rp 1.575.000</span></div>
                <div class="mg-total"><span>Dibayar</span><span>Rp 11.575.000</span></div>
            </div>
            <div class="mg-minus" aria-hidden="true">−</div>
            <div class="mg-receipt is-info">
                <h3>Invoice 2, rincian tagihan internet</h3>
                <p class="mg-tag">Hanya informasi, tidak perlu dibayar</p>
                <div class="mg-row"><span>200 Mbps, 1–2 November</span><span>Rp 280.000</span></div>
                <div class="mg-row"><span>350 Mbps, 3–30 November</span><span>Rp 6.860.000</span></div>
                <div class="mg-row"><span>Biaya admin & BHP USO</span><span>Rp 1.575.000</span></div>
                <div class="mg-total"><span>Biaya internet</span><span>Rp 8.715.000</span></div>
            </div>
        </div>
        <div class="mg-result">
            <div><div class="mg-amount">Rp 2.860.000</div><small class="text-muted">cashback bulan itu</small></div>
            <p>Selisih kedua invoice menjadi cashback mitra setelah Invoice 1 lunas dan dicairkan sesuai jadwal pencairan. Kompensasi gangguan layanan (SLA) mengurangi biaya internet sehingga cashback bertambah.</p>
        </div>
    </section>

    <section aria-labelledby="mg-pay">
        <h2 id="mg-pay">Membayar dengan transfer</h2>
        <p class="mg-lead">Pembayaran dicatat setelah tim billing memverifikasi bukti transfer dengan mutasi rekening SKYTAMA.</p>
        <div class="row g-4">
            <div class="col-lg-7">
                <ol class="mg-steps">
                    <li><strong>Transfer ke rekening SKYTAMA</strong><p>Gunakan salah satu rekening resmi di samping. Pembayaran dapat dilakukan penuh atau sebagian.</p></li>
                    <li><strong>Buka invoice, pilih Bayar</strong><p>Tombol Bayar tersedia di Dashboard dan menu Tagihan.</p></li>
                    <li><strong>Lengkapi formulir konfirmasi</strong>
                        <p>Data yang diperlukan:</p>
                        <div class="mg-fields"><span>Nominal</span><span>Tanggal transfer</span><span>Dari bank</span><span>Atas nama</span><span>Ke rekening SKYTAMA</span><span>Bukti (foto / PDF, maks. 5 MB)</span></div></li>
                    <li><strong>Verifikasi tim billing</strong><p>Status konfirmasi menjadi <span class="badge bg-label-warning">Menunggu dicek</span>. Selama proses verifikasi, konfirmasi masih dapat dibatalkan dan dikirim ulang.</p></li>
                    <li><strong>Hasil verifikasi melalui notifikasi</strong>
                        <div class="mg-outcome">
                            <div class="ok"><strong>Diterima.</strong> Pembayaran tercatat pada invoice beserta bank asal dan rekening tujuan.</div>
                            <div class="no"><strong>Ditolak.</strong> Keterangan penolakan tampil pada invoice. Silakan perbaiki data lalu kirim ulang.</div>
                        </div></li>
                </ol>
            </div>
            <div class="col-lg-5">
                <div class="mg-bank">
                    <h3 class="h6 mb-3">Rekening SKYTAMA</h3>
                    @forelse($accounts as $account)
                        <div class="{{ $loop->last ? '' : 'mb-3 pb-3 border-bottom' }}">
                            <div class="text-muted small">{{ $account->bankLabel() }}{{ $account->label ? ', '.$account->label : '' }}</div>
                            <div class="num">{{ $account->account_number }}</div>
                            <div class="small">a.n. {{ $account->account_name }}</div>
                        </div>
                    @empty
                        <p class="text-muted small mb-0">Nomor rekening belum tersedia. Silakan hubungi tim billing SKYTAMA.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </section>

    <section aria-labelledby="mg-talk">
        <h2 id="mg-talk">Pertanyaan tagihan</h2>
        <div class="row g-4 align-items-center">
            <div class="col-lg-6">
                <p class="mg-lead mb-3">Setiap invoice dilengkapi kolom <strong>Pertanyaan tagihan</strong> pada halaman detailnya. Gunakan kolom ini untuk klarifikasi rincian tagihan, kompensasi gangguan layanan, atau konfirmasi lainnya. Tim billing SKYTAMA menerima notifikasi dan menanggapi pada invoice yang sama.</p>
                <p class="mg-lead mb-0">Ikon pesan di bagian atas membuka seluruh pertanyaan Anda; angka merah menandakan tanggapan yang belum dibaca. Apabila klarifikasi memerlukan koreksi, tim billing memperbarui invoice sebelum pembayaran.</p>
            </div>
            <div class="col-lg-6">
                <div class="mg-chat" aria-label="Contoh pertanyaan tagihan">
                    <div class="mg-bubble me"><small>Mitra</small>Mohon konfirmasi, apakah gangguan layanan pada 10 November sudah diperhitungkan dalam tagihan ini?</div>
                    <div class="mg-bubble them"><small>Tim Billing SKYTAMA</small>Sudah. Gangguan tercatat 7 jam dan kompensasinya masuk pada rincian tagihan internet, sehingga cashback bulan ini bertambah.</div>
                    <div class="mg-bubble me"><small>Mitra</small>Terima kasih atas konfirmasinya. Pembayaran kami proses hari ini.</div>
                </div>
            </div>
        </div>
    </section>

    <section class="mg-faq" aria-labelledby="mg-faq">
        <h2 id="mg-faq">Pertanyaan umum</h2>
        <details><summary>Mengapa tagihan bulan berjalan belum tersedia?</summary><p>Tagihan diterbitkan setelah bulan pemakaian berakhir. Pemakaian bulan berjalan akan tersedia pada awal bulan berikutnya.</p></details>
        <details><summary>Apakah pembayaran dapat dilakukan sebagian?</summary><p>Dapat. Isi nominal sesuai transfer. Setelah diverifikasi, sisa tagihan berkurang dan invoice berstatus lunas ketika sisa tagihan nol.</p></details>
        <details><summary>Bagaimana jika terdapat kesalahan pada konfirmasi pembayaran?</summary><p>Selama status masih <em>Menunggu dicek</em>, pilih Batalkan pada halaman invoice lalu kirim ulang konfirmasi dengan data yang benar.</p></details>
        <details><summary>Kapan cashback dicairkan?</summary><p>Cashback diterbitkan setelah invoice lunas dan dicairkan SKYTAMA sesuai jadwal pencairan{{ $service?->cashback_payout_day ? ' (tanggal '.$service->cashback_payout_day.' tiap bulan)' : '' }}. Statusnya dapat dipantau pada menu Cashback.</p></details>
        <details><summary>Bagaimana cara mencetak invoice?</summary><p>Pilih Cetak pada menu Tagihan atau halaman invoice. Rincian tagihan internet tercetak sebagai lampiran.</p></details>
    </section>

</div>
@endsection
