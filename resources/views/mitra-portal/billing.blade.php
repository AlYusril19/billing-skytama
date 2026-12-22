@extends('layouts.app')

@section('title', 'Invoice '.$billing->invoice_number)

@php
    $invoiceColors = ['paid' => 'success', 'unpaid' => 'warning', 'cancelled' => 'secondary'];
    $invoiceLabels = ['paid' => 'Lunas', 'unpaid' => 'Belum lunas', 'cancelled' => 'Dibatalkan'];
    $outstanding = $billing->outstandingAmount();
    $canPay = $billing->status === 'unpaid' && ! $hasPending && $outstanding > 0;
@endphp

@section('content')

<x-page-header :title="'Invoice '.$billing->invoice_number"
               :subtitle="'Pemakaian '.$billing->period_start?->translatedFormat('F Y').' · jatuh tempo '.$billing->due_date?->format('d/m/Y')">
    <x-slot:actions>
        <a href="{{ route('mitra-portal.billings.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Tagihan</a>
        <a href="{{ route('mitra-portal.invoice', $billing) }}" data-print-frame class="btn btn-sm btn-outline-primary"><i class="bx bx-printer me-1" aria-hidden="true"></i>Cetak</a>
    </x-slot:actions>
</x-page-header>

<div class="row g-4">
    <div class="col-lg-7">
        <x-card title="Rincian tagihan" class="mb-4">
            <div class="d-flex flex-wrap gap-3 mb-3">
                <span class="badge bg-label-{{ $invoiceColors[$billing->status] ?? 'secondary' }} fs-6">{{ $invoiceLabels[$billing->status] ?? $billing->status }}</span>
                @if($billing->isOverdue())<span class="badge bg-label-danger fs-6">Lewat jatuh tempo</span>@endif
            </div>
            <h3 class="h6">Invoice 1 — tagihan yang dibayar</h3>
            <table class="table table-sm">
                <tbody>
                    @foreach($billing->mitraInvoiceRows() ?? [['description' => $billing->package_name, 'amount' => $billing->total_amount]] as $row)
                        <tr><td>{{ $row['description'] }}</td><td class="text-end">@rupiah($row['amount'])</td></tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="fw-semibold"><td>Total</td><td class="text-end">@rupiah($billing->total_amount)</td></tr>
                    <tr><td>Sudah dibayar</td><td class="text-end">@rupiah($billing->paidAmount())</td></tr>
                    <tr class="fw-semibold"><td>Sisa tagihan</td><td class="text-end">@rupiah($outstanding)</td></tr>
                </tfoot>
            </table>
            @if($billing->mitraInternetRows() !== null)
                <details>
                    <summary class="fw-semibold">Invoice 2 — rincian tagihan internet (informasi): @rupiah($billing->mitraInternetTotal())</summary>
                    <table class="table table-sm mt-2 mb-2">
                        @foreach($billing->mitraInternetRows() as $row)
                            <tr><td class="small">{{ $row['description'] }}</td><td class="text-end small">{{ $row['amount'] < 0 ? '−' : '' }}@rupiah(abs($row['amount']))</td></tr>
                        @endforeach
                    </table>
                </details>
                <p class="small mb-0 mt-2">Cashback bulan ini (invoice 1 − invoice 2): <strong>@rupiah($billing->mitraCashback())</strong>, dibuat setelah invoice lunas.</p>
            @endif
        </x-card>

        <x-card title="Pembayaran tercatat" class="mb-4">
            <x-table>
                <caption class="visually-hidden">Pembayaran</caption>
                <thead><tr><th scope="col">Tanggal</th><th scope="col" class="text-end">Nominal</th><th scope="col">Metode</th><th scope="col">Dari bank</th><th scope="col">Ke rekening</th></tr></thead>
                <tbody>
                    @forelse($billing->payments as $payment)
                        <tr>
                            <td>{{ $payment->payment_date?->format('d/m/Y') }}</td>
                            <td class="text-end">@rupiah($payment->amount)</td>
                            <td>{{ $payment->methodLabel() }}@if($payment->reference_number)<small class="d-block text-muted">{{ $payment->reference_number }}</small>@endif</td>
                            <td class="small">{{ $payment->bankLabel() ?? '-' }}
                                @if($payment->sender_account_name)<small class="d-block text-muted">{{ trim(($payment->sender_account_number ?? '').' a.n. '.$payment->sender_account_name) }}</small>@endif</td>
                            <td class="small">{{ $payment->destinationAccount ? $payment->destinationAccount->bankLabel().' '.$payment->destinationAccount->account_number : '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-empty text="Belum ada pembayaran." /></td></tr>
                    @endforelse
                </tbody>
            </x-table>
        </x-card>

        <x-card title="Konfirmasi pembayaran" class="mb-4">
            <x-table>
                <caption class="visually-hidden">Konfirmasi pembayaran</caption>
                <thead><tr><th scope="col">Transfer</th><th scope="col" class="text-end">Nominal</th><th scope="col">Dari bank</th><th scope="col">Ke rekening</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    @forelse($confirmations as $c)
                        <tr>
                            <td>{{ $c->transfer_date->format('d/m/Y') }}
                                <a href="{{ route('mitra-portal.confirmations.proof', $c) }}" class="d-block small" data-proof-viewer
                                   data-proof-type="{{ $c->proofIsImage() ? 'image' : 'pdf' }}" data-proof-title="Bukti transfer {{ $c->transfer_date->format('d/m/Y') }} · Rp {{ number_format((float) $c->amount, 0, ',', '.') }}">Lihat bukti</a></td>
                            <td class="text-end">@rupiah($c->amount)</td>
                            <td class="small">{{ $c->senderLabel() }}</td>
                            <td class="small">{{ $c->destinationLabel() ?? '-' }}</td>
                            <td>
                                <span class="badge bg-label-{{ $c->statusColor() }}">{{ $c->statusLabel() }}</span>
                                @if($c->decision_note)<small class="d-block text-muted">{{ $c->decision_note }}</small>@endif
                                @if($c->isPending())
                                    <form method="POST" action="{{ route('mitra-portal.confirmations.cancel', $c) }}" class="mt-1" onsubmit="return confirm('Batalkan konfirmasi ini?')">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-link text-danger p-0">Batalkan</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-empty text="Belum ada konfirmasi pembayaran." /></td></tr>
                    @endforelse
                </tbody>
            </x-table>
        </x-card>
    </div>

    <div class="col-lg-5">
        <div id="bayar">
        @if($canPay)
            <x-card title="Bayar & kirim bukti transfer" subtitle="Lakukan transfer ke rekening resmi SKYTAMA, lalu lengkapi formulir ini. Pembayaran dicatat setelah diverifikasi tim billing." class="mb-4">
                <form method="POST" action="{{ route('mitra-portal.confirmations.store', $billing) }}" enctype="multipart/form-data">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label" for="amount">Nominal transfer</label>
                        <input type="number" min="1" max="{{ $outstanding }}" step="1" id="amount" name="amount" class="form-control @error('amount') is-invalid @enderror"
                               value="{{ old('amount', (int) round($outstanding)) }}" required>
                        <small class="text-muted">Sisa tagihan @rupiah($outstanding).</small>
                        @error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="transfer_date">Tanggal transfer</label>
                        <input type="date" id="transfer_date" name="transfer_date" max="{{ today()->toDateString() }}" class="form-control @error('transfer_date') is-invalid @enderror"
                               value="{{ old('transfer_date', today()->toDateString()) }}" required>
                        @error('transfer_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <fieldset class="mb-3">
                        <legend class="form-label fs-6 fw-semibold mb-2">Dari bank (rekening Anda)</legend>
                        <label class="form-label small" for="sender_bank">Bank asal</label>
                        <select id="sender_bank" name="sender_bank" class="form-select mb-2 @error('sender_bank') is-invalid @enderror" required data-other-toggle="sender-bank-other">
                            <option value="">Pilih bank…</option>
                            @foreach($banks as $code => $name)
                                <option value="{{ $code }}" @selected(old('sender_bank') === $code)>{{ $name }}</option>
                            @endforeach
                        </select>
                        @error('sender_bank')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div id="sender-bank-other" @if(old('sender_bank') !== \App\Support\Banks::OTHER) hidden @endif>
                            <label class="form-label small" for="sender_bank_name">Nama bank lainnya</label>
                            <input type="text" id="sender_bank_name" name="sender_bank_name" maxlength="100" class="form-control mb-2 @error('sender_bank_name') is-invalid @enderror" value="{{ old('sender_bank_name') }}">
                            @error('sender_bank_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <label class="form-label small" for="sender_account_name">Atas nama</label>
                        <input type="text" id="sender_account_name" name="sender_account_name" maxlength="100" class="form-control mb-2 @error('sender_account_name') is-invalid @enderror"
                               value="{{ old('sender_account_name') }}" required>
                        @error('sender_account_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <label class="form-label small" for="sender_account_number">No. rekening (opsional)</label>
                        <input type="text" id="sender_account_number" name="sender_account_number" maxlength="50" inputmode="numeric" class="form-control" value="{{ old('sender_account_number') }}">
                    </fieldset>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="destination_account_id">Ke rekening SKYTAMA</label>
                        @if($accounts->isNotEmpty())
                            <select id="destination_account_id" name="destination_account_id" class="form-select @error('destination_account_id') is-invalid @enderror" required>
                                <option value="">Pilih rekening tujuan…</option>
                                @foreach($accounts as $account)
                                    <option value="{{ $account->id }}" @selected((int) old('destination_account_id') === $account->id)>{{ $account->bankLabel() }} · {{ $account->account_number }} a.n. {{ $account->account_name }}</option>
                                @endforeach
                            </select>
                            @error('destination_account_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        @else
                            <p class="small text-muted mb-0">Rekening tujuan belum tersedia; cantumkan pada catatan.</p>
                        @endif
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="reference_number">No. referensi transfer (opsional)</label>
                        <input type="text" id="reference_number" name="reference_number" maxlength="100" class="form-control" value="{{ old('reference_number') }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="proof">Bukti transfer</label>
                        <input type="file" id="proof" name="proof" accept="image/*,application/pdf" class="form-control @error('proof') is-invalid @enderror" required
                               data-proof-upload data-max-mb="5" aria-describedby="proof-help">
                        <small class="text-muted d-block" id="proof-help">Foto / screenshot bukti transfer atau PDF. Foto besar otomatis diperkecil.</small>
                        @error('proof')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="notes">Catatan (opsional)</label>
                        <textarea id="notes" name="notes" rows="2" maxlength="500" class="form-control">{{ old('notes') }}</textarea>
                    </div>
                    <button type="submit" class="btn btn-primary w-100"><i class="bx bx-send me-1" aria-hidden="true"></i>Kirim konfirmasi pembayaran</button>
                </form>
            </x-card>
        @elseif($billing->status === 'unpaid' && $hasPending)
            <div class="alert alert-info mb-4">Konfirmasi pembayaran sedang diverifikasi tim billing SKYTAMA. Notifikasi dikirim setelah verifikasi selesai.</div>
        @endif
        </div>

        <x-comments :subject="$billing" title="Pertanyaan tagihan" class="mt-0" />
    </div>
</div>

<script>
document.querySelectorAll('[data-other-toggle]').forEach(function (select) {
    var target = document.getElementById(select.dataset.otherToggle);
    var sync = function () { target.hidden = select.value !== '{{ \App\Support\Banks::OTHER }}'; };
    select.addEventListener('change', sync);
    sync();
});
</script>

<x-proof-viewer />

@endsection
