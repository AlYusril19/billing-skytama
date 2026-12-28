@extends('layouts.app')

@section('title', 'Catat Pembayaran')

@php($remaining = $billing->outstandingAmount())

@section('content')

<x-page-header title="Catat Pembayaran" subtitle="{{ $billing->invoice_number }} · {{ $billing->customer_name }}">
    <x-slot:actions>
        <x-button.cancel :href="$returnTo ?? route('billings.show', $billing)">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<div class="row g-4">
    <div class="col-lg-4 order-lg-2">
        @if($otherUnpaid->isNotEmpty())
            <x-card title="Tagihan Lain Belum Lunas" class="mb-4">
                <p class="small text-muted">Kelebihan bayar akan melunasi tagihan ini (urut jatuh tempo).</p>
                <ul class="list-unstyled small mb-0">
                    @foreach($otherUnpaid as $other)
                        <li class="d-flex justify-content-between border-bottom py-1">
                            <span><a href="{{ route('billings.show', $other) }}">{{ $other->invoice_number }}</a><br>
                                <span class="text-muted">{{ $other->service_number }} · jatuh tempo {{ $other->due_date->format('d/m/Y') }}</span></span>
                            <strong>@rupiah($other->outstandingAmount())</strong>
                        </li>
                    @endforeach
                </ul>
            </x-card>
        @endif

        <x-card title="Tagihan">
            <dl class="row small mb-0">
                <dt class="col-6 text-muted fw-normal">Pelanggan</dt>
                <dd class="col-6"><x-customer-name :customer="$billing->customer" :name="$billing->customer_name" /></dd>
                <dt class="col-6 text-muted fw-normal">Paket</dt>
                <dd class="col-6">{{ $billing->package_name }}</dd>
                <dt class="col-6 text-muted fw-normal">Jatuh tempo</dt>
                <dd class="col-6">
                    {{ $billing->due_date->format('d/m/Y') }}
                    @if($billing->isOverdue())<span class="badge bg-label-danger">{{ $billing->daysPastDue() }} hari lewat</span>@endif
                </dd>
                <dt class="col-6 text-muted fw-normal">Total</dt>
                <dd class="col-6">@rupiah($billing->total_amount)</dd>
                <dt class="col-6 text-muted fw-normal">Sudah dibayar</dt>
                <dd class="col-6">@rupiah($billing->paidAmount())</dd>
                <dt class="col-6 fw-semibold">Sisa</dt>
                <dd class="col-6 fw-semibold text-warning mb-0">@rupiah($remaining)</dd>
            </dl>
        </x-card>
    </div>

    <div class="col-lg-8 order-lg-1">
        <form action="{{ route('billings.payments.store', $billing) }}" method="POST" enctype="multipart/form-data" novalidate id="payment-form">
            @csrf
            @if($returnTo)<input type="hidden" name="return_to" value="{{ $returnTo }}">@endif

            @if($errors->any())
                <div class="alert alert-danger" role="alert">
                    <strong>Pembayaran belum tersimpan.</strong> Periksa kembali isian yang ditandai merah.
                </div>
            @endif

            <x-card title="Pembayaran">
                <div class="row">
                    <div class="col-md-6">
                        <x-form.input type="number" name="amount" label="Nominal (Rp)" required min="1" step="1"
                                      :value="(int) round($remaining)" inputmode="numeric"
                                      help="Terisi sisa tagihan. Ubah bila pelanggan membayar sebagian." />
                    </div>
                    <div class="col-md-6">
                        <x-form.input type="date" name="payment_date" label="Tanggal Bayar" required
                                      :value="now()->toDateString()" :max="now()->toDateString()" />
                    </div>
                    <div class="col-md-6">
                        <x-form.select name="payment_method" label="Metode" :options="\App\Models\Payment::METHODS"
                                       selected="cash" :placeholder="null" />
                    </div>
                    <div class="col-md-6">
                        <x-form.input name="reference_number" label="No. Referensi" placeholder="No. transaksi bank / bukti (opsional)" />
                    </div>
                    <div class="col-12">
                        @include('collection.partials.select2')
                        @include('payments._bank-fields', ['form' => 'payment-form'])
                    </div>
                    <div class="col-md-6">
                        @include('finance._cash-account', ['form' => 'payment-form'])
                    </div>
                    <div class="col-12">
                        @include('finance._proof', ['id' => 'payment-proof'])
                    </div>
                    <div class="col-12">
                        <x-form.textarea name="notes" label="Catatan" rows="2"></x-form.textarea>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="excess_to_deposit" value="1" id="excess_to_deposit" @checked(old('excess_to_deposit'))>
                            <label class="form-check-label" for="excess_to_deposit">
                                Terima kelebihan pembayaran
                            </label>
                            <small class="text-muted d-block">
                                Kelebihan melunasi tagihan lain pelanggan ini lebih dulu (jatuh tempo terlama), sisanya menjadi saldo deposit.
                                Tanpa centang, nominal tidak boleh melebihi sisa tagihan.
                            </small>
                        </div>
                    </div>
                    <div class="col-12">
                        <div id="excess-preview" class="alert alert-info small mt-3 mb-0" role="status" hidden></div>
                    </div>
                </div>

                <x-slot:footer>
                    <div class="d-flex justify-content-end gap-2">
                        <x-button.cancel :href="$returnTo ?? route('billings.show', $billing)" />
                        <x-button.save>Simpan Pembayaran</x-button.save>
                    </div>
                </x-slot:footer>
            </x-card>
        </form>
    </div>
</div>

{{-- Popup konfirmasi pembagian kelebihan bayar. --}}
<div class="modal fade" id="excess-modal" tabindex="-1" aria-labelledby="excess-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="excess-modal-title">Bayarkan juga tagihan lain?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body small" id="excess-modal-body"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Ubah Nominal</button>
                <button type="button" class="btn btn-primary" id="excess-confirm">Ya, Simpan Pembayaran</button>
            </div>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
(function () {
    const form = document.getElementById('payment-form');
    const amount = form.querySelector('[name=amount]');
    const accept = document.getElementById('excess_to_deposit');
    const preview = document.getElementById('excess-preview');
    const remaining = @json(round($remaining, 2));
    const current = @json($billing->invoice_number);
    const others = @json($otherUnpaid->map(fn ($b) => ['invoice' => $b->invoice_number, 'amount' => $b->outstandingAmount()])->values());
    const rupiah = v => 'Rp ' + Math.round(v).toLocaleString('id-ID');
    let confirmed = false;

    // Pembagian sama dengan server: tagihan ini → tagihan lain (jatuh tempo terlama) → deposit.
    function plan() {
        let left = Math.max(0, (Number(amount.value) || 0) - remaining);
        const rows = [[current, Math.min(Number(amount.value) || 0, remaining), 'lunas']];
        others.forEach(o => {
            if (left <= 0) return;
            const take = Math.min(left, o.amount);
            rows.push([o.invoice, take, take >= o.amount ? 'lunas' : 'sebagian']);
            left -= take;
        });
        return {excess: (Number(amount.value) || 0) > remaining, rows, deposit: left};
    }

    function render() {
        const p = plan();
        if (!p.excess || !accept.checked) { preview.hidden = true; return ''; }
        const html = '<strong>Pembagian pembayaran ' + rupiah(Number(amount.value)) + ':</strong><ul class="mb-0 mt-1">'
            + p.rows.map(r => `<li>${r[0]}: ${rupiah(r[1])} (${r[2]})</li>`).join('')
            + (p.deposit > 0 ? `<li>Saldo deposit: ${rupiah(p.deposit)}</li>` : '')
            + '</ul><span class="d-block mt-1">Setiap tagihan mendapat bukti pembayaran sendiri.</span>';
        preview.innerHTML = html;
        preview.hidden = false;
        return html;
    }

    amount.addEventListener('input', render);
    accept.addEventListener('change', render);
    render();

    form.addEventListener('submit', function (event) {
        const p = plan();
        if (p.excess && accept.checked && !confirmed && window.bootstrap) {
            event.preventDefault();
            document.getElementById('excess-modal-body').innerHTML = render();
            bootstrap.Modal.getOrCreateInstance(document.getElementById('excess-modal')).show();
            return;
        }
        form.querySelector('[type=submit]').disabled = true;
    });

    document.getElementById('excess-confirm').addEventListener('click', function () {
        confirmed = true;
        this.disabled = true;
        form.requestSubmit();
    });
})();
</script>
@endpush
