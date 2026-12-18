@extends('layouts.app')

@php($customer = $assignment->customer)
@section('title', 'Tagih '.$customer?->name)

@section('content')

<x-page-header :title="$customer?->fieldName()" :subtitle="($customer?->alias ? 'KTP: '.$customer->name.' · ' : '').$customer?->customer_code.' · '.($assignment->village_name ?: 'Tanpa desa').' · Periode '.$assignment->period?->code">
    <x-slot:actions>
        <x-button.cancel :href="route('collection.my.index')">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

@unless($assignment->isActive())
    <div class="alert alert-secondary">Penugasan ini sudah ditutup ({{ \App\Models\CollectionAssignment::END_REASONS[$assignment->end_reason] ?? $assignment->end_reason }}). Hanya bisa dilihat.</div>
@endunless

<div class="card mb-3">
    <div class="card-body">
        <div class="d-flex flex-wrap gap-2 mb-2">
            @include('collection.partials.state-badge', ['state' => $stats['state']])
            <span class="badge bg-label-info">{{ $assignment->visitLabel() }}</span>
        </div>
        <div class="row g-2 small">
            <div class="col-6"><span class="text-muted d-block">Outstanding</span><strong class="fs-5">@rupiah($stats['outstanding'])</strong></div>
            <div class="col-6"><span class="text-muted d-block">Setoran disahkan</span><strong class="fs-5">@rupiah($stats['collected'])</strong></div>
        </div>
        <hr>
        <div class="small">
            <div class="mb-1"><i class="bx bx-map me-1" aria-hidden="true"></i>{{ $customer?->address }}</div>
            <div class="d-flex flex-wrap gap-2 mt-2">
                @if($customer?->phone)
                    <a href="tel:{{ $customer->phone }}" class="btn btn-sm btn-outline-primary"><i class="bx bx-phone me-1" aria-hidden="true"></i>Telepon</a>
                    @php($wa = \App\Services\Notification\NotificationService::normalizePhone($customer->phone))
                    @if($wa)<a href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success"><i class="bx bxl-whatsapp me-1" aria-hidden="true"></i>WhatsApp</a>@endif
                @endif
                @if($customer?->google_maps_url)
                    <a href="{{ $customer->google_maps_url }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary"><i class="bx bx-navigation me-1" aria-hidden="true"></i>Maps</a>
                @endif
            </div>
        </div>
    </div>
</div>

<h2 class="h6">Tagihan</h2>
<div class="list-group mb-3">
    @foreach($assignment->billings as $billing)
        <div class="list-group-item">
            <div class="d-flex justify-content-between">
                <div>
                    <div class="fw-semibold">{{ $billing->invoice_number }}</div>
                    <small class="text-muted">{{ $billing->period_start?->format('d/m/Y') }} – {{ $billing->period_end?->format('d/m/Y') }} · jatuh tempo {{ $billing->due_date?->format('d/m/Y') }}</small>
                </div>
                <div class="text-end text-nowrap ps-2">
                    <div class="fw-bold">@rupiah($billing->outstandingAmount())</div>
                    <small class="text-muted">dari @rupiah($billing->total_amount)</small>
                </div>
            </div>
        </div>
    @endforeach
</div>

@if($assignment->isActive())
    @canany(['collection.visit', 'collection.receive-payment'])
        @php($available = round($payable->sum('available'), 2))
        @php($canPay = auth()->user()->can('collection.receive-payment') && $available > 0)
        @php($canVisit = auth()->user()->can('collection.visit'))
        @php($outcome = old('outcome', $canPay ? 'paid' : 'not_paid'))
        <form action="{{ route('collection.my.report', $assignment) }}" method="POST" enctype="multipart/form-data" class="card mb-3" id="report-form" novalidate>
            @csrf
            <div class="card-header pb-2"><h2 class="h6 mb-0">Laporan penagihan</h2></div>
            <div class="card-body">
                @if($errors->any())
                    <div class="alert alert-danger small py-2" role="alert">{{ $errors->first() }}</div>
                @endif

                <fieldset class="mb-3">
                    <legend class="form-label">Apakah pelanggan membayar?</legend>
                    <div class="btn-group w-100" role="group">
                        <input type="radio" class="btn-check" name="outcome" id="outcome-paid" value="paid" autocomplete="off" @checked($outcome === 'paid') @disabled(! $canPay)>
                        <label class="btn btn-outline-success py-2" for="outcome-paid"><i class="bx bx-money me-1" aria-hidden="true"></i>Bayar</label>
                        <input type="radio" class="btn-check" name="outcome" id="outcome-not-paid" value="not_paid" autocomplete="off" @checked($outcome === 'not_paid') @disabled(! $canVisit)>
                        <label class="btn btn-outline-danger py-2" for="outcome-not-paid"><i class="bx bx-x-circle me-1" aria-hidden="true"></i>Tidak bayar</label>
                    </div>
                    @if($available <= 0)
                        <div class="form-text">Seluruh sisa tagihan sudah tercatat sebagai setoran yang menunggu pengesahan.</div>
                    @endif
                </fieldset>

                {{-- Bayar: lunas otomatis tercatat, sebagian wajib alasan --}}
                <div data-section="paid" @if($outcome !== 'paid') hidden @endif>
                    <div class="d-flex justify-content-between align-items-center bg-label-success rounded px-3 py-2 mb-3">
                        <span class="small">Sisa yang harus dibayar</span>
                        <strong data-available="{{ $available }}">@rupiah($available)</strong>
                    </div>
                    <div class="mb-3">
                        <label for="amount" class="form-label">Nominal diterima <span class="text-danger" aria-hidden="true">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text">Rp</span>
                            <input type="number" id="amount" name="amount" class="form-control form-control-lg @error('amount') is-invalid @enderror"
                                   value="{{ old('amount', (int) $available) }}" min="1" max="{{ (int) $available }}" step="1" inputmode="numeric">
                        </div>
                        @error('amount')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        <div class="mt-2">
                            <div class="small fw-semibold text-success" data-when="full"><i class="bx bx-check-circle me-1" aria-hidden="true"></i>Lunas. Tercatat "Sudah dikunjungi dan bayar lunas".</div>
                            <div class="small fw-semibold text-warning" data-when="partial" hidden><i class="bx bx-error-circle me-1" aria-hidden="true"></i>Bayar sebagian, kurang <span data-shortfall></span>. Isi alasannya di bawah.</div>
                        </div>
                    </div>
                    <div class="mb-3" data-when="partial" hidden>
                        <label for="paid-reason" class="form-label">Alasan pembayaran tidak sesuai tagihan <span class="text-danger" aria-hidden="true">*</span></label>
                        <textarea id="paid-reason" name="reason" rows="2" class="form-control @error('reason') is-invalid @enderror" placeholder="mis. sisanya dibayar tanggal 10">{{ old('outcome') === 'paid' ? old('reason') : '' }}</textarea>
                        @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <label for="paid-promised" class="form-label mt-2">Janji pelunasan (opsional)</label>
                        <input type="date" id="paid-promised" name="promised_date" class="form-control" value="{{ old('outcome') === 'paid' ? old('promised_date') : '' }}">
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label for="received_at" class="form-label">Tanggal terima</label>
                            <input type="date" id="received_at" name="received_at" class="form-control" value="{{ old('received_at', now()->toDateString()) }}" max="{{ now()->toDateString() }}">
                        </div>
                        <div class="col-sm-6">
                            <span class="form-label d-block">Metode</span>
                            <div class="d-flex flex-wrap gap-3 pt-1">
                                @foreach(\App\Models\CollectionReceipt::METHODS as $value => $label)
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="payment_method" id="method-{{ $value }}" value="{{ $value }}" @checked(old('payment_method', 'cash') === $value)>
                                        <label class="form-check-label" for="method-{{ $value }}">{{ $label }}</label>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    @include('payments._bank-fields', ['form' => 'report-form', 'compact' => true, 'destinationOptional' => true])
                    <div class="mb-3">
                        <label for="proof" class="form-label">Foto bukti (opsional)</label>
                        <input type="file" id="proof" name="proof" accept="image/*" capture="environment" class="form-control @error('proof') is-invalid @enderror"
                               data-proof-upload data-max-mb="4">
                        @error('proof')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <p class="small text-muted mb-3">Setelah disimpan, kwitansi bisa dicetak atau diperlihatkan ke pelanggan. Tagihan baru lunas setelah setoran disahkan kantor.</p>
                </div>

                {{-- Tidak bayar: pilih keterangan sesuai status kunjungan --}}
                <div data-section="not_paid" @if($outcome !== 'not_paid') hidden @endif>
                    <fieldset class="mb-3">
                        <legend class="form-label">Keterangan</legend>
                        <div class="list-group">
                            @foreach(\App\Models\CollectionVisit::NOT_PAID_STATUSES as $value => $label)
                                <label class="list-group-item d-flex gap-2 align-items-center py-2">
                                    <input class="form-check-input flex-shrink-0 m-0" type="radio" name="status" value="{{ $value }}" @checked(old('status') === $value)
                                           data-needs-reason="{{ in_array($value, \App\Models\CollectionVisit::REASON_REQUIRED, true) ? 1 : 0 }}">
                                    <span>{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('status')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </fieldset>
                    <div class="mb-3" data-reason-wrap hidden>
                        <label for="np-reason" class="form-label">Alasan <span class="text-danger" aria-hidden="true">*</span></label>
                        <textarea id="np-reason" name="reason" rows="2" class="form-control @error('reason') is-invalid @enderror" placeholder="mis. menunggu gajian">{{ old('outcome') === 'not_paid' ? old('reason') : '' }}</textarea>
                        @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="np-promised" class="form-label">Janji bayar (opsional)</label>
                        <input type="date" id="np-promised" name="promised_date" class="form-control" value="{{ old('outcome') === 'not_paid' ? old('promised_date') : '' }}">
                    </div>
                </div>

                <x-form.textarea name="notes" label="Catatan (opsional)" rows="2" />
                <button class="btn btn-primary btn-lg w-100"><i class="bx bx-save me-1" aria-hidden="true"></i>Simpan Laporan</button>
            </div>
        </form>

        @push('scripts')
        <script>
            (function () {
                var form = document.getElementById('report-form');
                if (!form) return;
                var available = parseFloat(form.querySelector('[data-available]').dataset.available) || 0;
                var amount = form.querySelector('#amount');
                var rupiah = function (v) { return 'Rp' + Math.round(v).toLocaleString('id-ID'); };
                var sections = form.querySelectorAll('[data-section]');

                // Hanya field di bagian yang tampil yang ikut terkirim.
                var enable = function (root, on) {
                    root.querySelectorAll('input, textarea, select').forEach(function (el) { el.disabled = !on; });
                };
                var refreshPaid = function () {
                    var sec = form.querySelector('[data-section="paid"]');
                    if (sec.hidden) return;
                    var v = parseFloat(amount.value) || 0;
                    var partial = v > 0 && v < available;
                    sec.querySelectorAll('[data-when="full"]').forEach(function (el) { el.hidden = partial; });
                    sec.querySelectorAll('[data-when="partial"]').forEach(function (el) { el.hidden = !partial; enable(el, partial); });
                    var s = sec.querySelector('[data-shortfall]');
                    if (s) s.textContent = rupiah(available - v);
                };
                var refreshNotPaid = function () {
                    var sec = form.querySelector('[data-section="not_paid"]');
                    if (sec.hidden) return;
                    var checked = sec.querySelector('input[name="status"]:checked');
                    var wrap = sec.querySelector('[data-reason-wrap]');
                    var needs = !!checked && checked.dataset.needsReason === '1';
                    wrap.hidden = !needs;
                    enable(wrap, needs);
                };
                var setSection = function (name) {
                    sections.forEach(function (sec) {
                        var on = sec.dataset.section === name;
                        sec.hidden = !on;
                        enable(sec, on);
                    });
                    refreshPaid();
                    refreshNotPaid();
                };

                form.querySelectorAll('input[name="outcome"]').forEach(function (r) {
                    r.addEventListener('change', function () { setSection(r.value); });
                });
                form.querySelectorAll('input[name="status"]').forEach(function (r) { r.addEventListener('change', refreshNotPaid); });
                if (amount) amount.addEventListener('input', refreshPaid);
                var current = form.querySelector('input[name="outcome"]:checked');
                setSection(current ? current.value : 'not_paid');
            })();
        </script>
        @endpush
    @endcanany
@endif

<h2 class="h6">Riwayat setoran</h2>
<ul class="list-group mb-3">
    @forelse($assignment->receipts->sortByDesc('id') as $r)
        <li class="list-group-item d-flex justify-content-between small">
            <span>{{ $r->received_at->format('d/m/Y') }} · {{ \App\Models\CollectionReceipt::METHODS[$r->payment_method] ?? $r->payment_method }}
                @if($r->visit_id)· <a href="{{ route('collection.kwitansi', ['visit' => $r->visit_id, 'ulang' => 1]) }}"><i class="bx bx-printer" aria-hidden="true"></i> Cetak ulang kwitansi</a>@endif
                @if($r->review_note)<span class="d-block text-muted">{{ $r->review_note }}</span>@endif
                <a href="{{ route('comments.show', ['setoran', $r->id]) }}" class="d-block mt-1"><i class="bx bx-message-rounded-dots" aria-hidden="true"></i> Diskusi setoran</a></span>
            <span class="text-end">@rupiah($r->amount)<span class="d-block badge bg-label-{{ ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'][$r->status] }}">{{ \App\Models\CollectionReceipt::STATUSES[$r->status] }}</span></span>
        </li>
    @empty
        <li class="list-group-item small text-muted">Belum ada setoran.</li>
    @endforelse
</ul>

<h2 class="h6">Riwayat kunjungan</h2>
<ul class="list-group mb-3">
    @forelse($assignment->visits->sortByDesc('visited_at') as $v)
        <li class="list-group-item small">
            <strong>{{ $v->statusLabel() }}</strong> · {{ $v->visited_at->format('d/m/Y H:i') }}
            @if($v->promised_date)<span class="d-block">Janji bayar: {{ $v->promised_date->format('d/m/Y') }}</span>@endif
            @if($v->reason)<span class="d-block text-muted">Alasan: {{ $v->reason }}</span>@endif
            @if($v->notes)<span class="d-block text-muted">{{ $v->notes }}</span>@endif
            <a href="{{ route('comments.show', ['kunjungan', $v->id]) }}" class="d-inline-block mt-1"><i class="bx bx-message-rounded-dots" aria-hidden="true"></i> Diskusi kunjungan</a>
        </li>
    @empty
        <li class="list-group-item small text-muted">Belum ada kunjungan.</li>
    @endforelse
</ul>

<x-comments :subject="$assignment" title="Diskusi & evaluasi penugasan" class="mb-3" />

@include('collection.partials.select2')

@endsection
