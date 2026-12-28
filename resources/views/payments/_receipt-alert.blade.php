{{-- Tawaran cetak kwitansi setelah pembayaran dicatat (detail tagihan & daftar tagihan). --}}
@if(session('receipt_payment_id'))
    <div class="alert alert-info d-flex flex-wrap align-items-center justify-content-between gap-2 d-print-none" role="status">
        <span><i class="bx bx-receipt me-1" aria-hidden="true"></i>Pembayaran tercatat. Cetak kwitansinya untuk pelanggan?</span>
        <a href="{{ route('payments.receipt', [session('receipt_payment_id'), 'cetak' => 1]) }}" target="_blank" rel="noopener" class="btn btn-sm btn-primary">
            <i class="bx bx-printer me-1" aria-hidden="true"></i>Cetak Kwitansi 58mm<span class="visually-hidden"> (tab baru)</span>
        </a>
    </div>
@endif
