@extends('layouts.app')

@section('title', 'Koreksi '.$billing->invoice_number)

@section('content')

@php
    $cancelled = $billing->status === 'cancelled';
    $action = old('action', $correctionBlock ? 'cancel' : 'correct');
    $selectedPackage = (int) old('service_package_id', $service?->service_package_id);
    $dedicated = (bool) $packages->firstWhere('id', $selectedPackage)?->catalog?->isDedicated();
@endphp

<x-page-header :title="$requestOnly ? 'Ajukan Take Down Tagihan' : ($cancelled ? 'Terbitkan Ulang Tagihan' : 'Take Down & Koreksi Tagihan')"
               subtitle="{{ $billing->invoice_number }} · {{ $billing->customer_name }}">
    <x-slot:actions>
        <x-button.cancel :href="route('billings.show', $billing)">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

@if($pending)
    <div class="alert alert-warning" role="status">
        <i class="bx bx-time me-1" aria-hidden="true"></i>Take down tagihan ini sudah diajukan {{ $pending->requester?->name }} dan menunggu persetujuan admin.
        <a href="{{ route('billing-takedowns.index') }}" class="alert-link">Lihat pengajuan</a>
    </div>
@endif
@if($pending && $requestOnly)
@elseif($block || ($cancelled && $correctionBlock))
    <div class="alert alert-secondary" role="alert">
        <i class="bx bx-block me-1" aria-hidden="true"></i><strong>Tagihan ini tidak bisa dikoreksi.</strong> {{ $block ?? $correctionBlock }}
    </div>
@else
@if($requestOnly)
    <div class="alert alert-info" role="status">Pengajuan dikirim ke admin. Tagihan dan layanan <strong>belum berubah</strong> sampai disetujui.</div>
@endif
<form action="{{ route('billings.correction.store', $billing) }}" data-request="{{ $requestOnly ? 1 : 0 }}" method="POST" id="correction-form" novalidate
      data-pristine="{{ ! $cancelled && ! old('action') ? 1 : 0 }}" data-preview="{{ route('billings.correction.preview', $billing) }}">
    @csrf
    <div class="row g-4">
        <div class="col-lg-7">
            @if($errors->any())
                <div class="alert alert-danger" role="alert">
                    <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            @if($cancelled)
                <input type="hidden" name="action" value="correct">
            @else
                <x-card title="Yang dilakukan" class="mb-4">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="radio" name="action" id="action-correct" value="correct" @checked($action === 'correct') @disabled($correctionBlock)>
                        <label class="form-check-label" for="action-correct">
                            <strong>Betulkan layanan & terbitkan ulang</strong>
                            <span class="d-block small text-muted">{{ $correctionBlock ?? 'Tagihan ini dan tagihan sesudahnya dihitung ulang dari data layanan yang benar.' }}</span>
                        </label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="action" id="action-cancel" value="cancel" @checked($action === 'cancel')>
                        <label class="form-check-label" for="action-cancel">
                            <strong>Batalkan tagihan saja</strong>
                            <span class="d-block small text-muted">Bulan ini tidak ditagih dan layanan tidak berubah. Bisa diterbitkan ulang nanti.</span>
                        </label>
                    </div>
                </x-card>
            @endif

            @unless($correctionBlock)
            <fieldset id="correction-fields">
                <x-card title="Data layanan yang benar" class="mb-4">
                    <x-form.select name="service_package_id" label="Paket" required>
                        @foreach($packages as $package)
                            <option value="{{ $package->id }}" data-price="{{ (float) $package->monthly_price }}"
                                    data-dedicated="{{ $package->catalog?->isDedicated() ? 1 : 0 }}" @selected($selectedPackage === $package->id)>
                                {{ $package->name }} — Rp {{ number_format((float) $package->monthly_price, 0, ',', '.') }}@if($package->id === $service->service_package_id) (sekarang)@endif
                            </option>
                        @endforeach
                    </x-form.select>

                    @include('customer-services._dedicated-pricing', [
                        'id' => 'dedicated-pricing',
                        'hidden' => ! $dedicated,
                        'pricing' => $service->base_price !== null ? [
                            'base_price' => (float) $service->base_price, 'components' => $service->price_components,
                            'bandwidth_down' => $service->bandwidth_down, 'bandwidth_up' => $service->bandwidth_up,
                        ] : null,
                        'showCashback' => false,
                    ])
                    <div id="regular-price">
                        <x-form.input type="number" name="monthly_price" label="Harga Bulanan (Rp)" min="0" step="1000"
                                      :value="$service->base_price === null ? (float) $service->monthly_price : ''" help="Kosong = harga paket." />
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <x-form.input type="date" name="activation_date" label="Tanggal Aktivasi" required :readonly="! $canShift"
                                          :value="$service->activation_date?->format('Y-m-d')" />
                        </div>
                        <div class="col-md-6">
                            @if($canShift)
                                <x-form.select name="billing_term" label="Aturan Bayar" required placeholder=""
                                               :options="\App\Models\CustomerService::BILLING_TERMS" :selected="$service->billing_term ?: 'prepaid'" />
                            @else
                                <input type="hidden" name="billing_term" value="{{ $service->billing_term ?: 'prepaid' }}">
                                <p class="form-label mb-2">Aturan Bayar</p>
                                <p class="mb-3">{{ \App\Models\CustomerService::BILLING_TERMS[$service->billing_term ?: 'prepaid'] }}</p>
                            @endif
                        </div>
                    </div>
                    @unless($canShift)
                        <p class="form-text mb-0">Tanggal aktivasi dan aturan bayar hanya bisa dibetulkan dari tagihan paling lama layanan ini.</p>
                    @endunless
                </x-card>
            </fieldset>
            @endunless

            <x-card title="Alasan" class="mb-4">
                <x-form.textarea name="reason" label="Alasan" rows="2" required maxlength="500" placeholder="Contoh: salah pilih paket saat input layanan" />
                @if($whatsappEnabled && ! $correctionBlock)
                    <div class="form-check" id="notify-field">
                        <input class="form-check-input" type="checkbox" name="notify" id="notify" value="1" @checked(old('notify'))>
                        <label class="form-check-label" for="notify">Kirim tagihan yang benar ke WhatsApp pelanggan</label>
                    </div>
                @endif
            </x-card>
        </div>

        <div class="col-lg-5">
            <x-card title="Sebelum → sesudah" class="mb-4">
                <div id="correction-preview" class="small" aria-live="polite"><span class="text-muted">Menghitung…</span></div>
                <x-slot:footer>
                    <div class="d-flex justify-content-end gap-2">
                        <button type="submit" class="btn btn-danger" id="correction-submit">Simpan</button>
                    </div>
                </x-slot:footer>
            </x-card>
            @if($hasPendingOnline)
                <div class="alert alert-warning small" role="status">Pelanggan sudah membuka pembayaran online untuk tagihan ini. Bila tetap dibayar dengan nominal lama, kelebihannya masuk ke tagihan lain atau saldo deposit.</div>
            @endif
            <ul class="small text-muted ps-3">
                <li>Nomor invoice tetap sama.</li>
                <li>Tagihan sebelum tagihan ini tidak diubah.</li>
                <li>Profile PPPoE di router diubah manual bila paketnya berganti.</li>
            </ul>
        </div>
    </div>
</form>
@endif

@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('correction-form');
    if (!form) return;
    const box = document.getElementById('correction-preview');
    const submit = document.getElementById('correction-submit');
    const fields = document.getElementById('correction-fields');
    const notify = document.getElementById('notify-field');
    const rupiah = v => 'Rp ' + Math.round(Number(v)).toLocaleString('id-ID');
    const date = v => new Date(v + 'T00:00:00').toLocaleDateString('id-ID', {day: '2-digit', month: 'short', year: 'numeric'});
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const action = () => (form.querySelector('[name="action"]:checked') || form.querySelector('[name="action"][type="hidden"]')).value;
    let timer, sequence = 0;

    function toggle() {
        const cancel = action() === 'cancel';
        submit.textContent = form.dataset.request === '1' ? 'Ajukan ke Admin' : cancel ? 'Batalkan Tagihan' : 'Simpan & Terbitkan Ulang';
        if (notify) notify.hidden = cancel;
        if (!fields) return;
        fields.hidden = cancel;
        fields.disabled = cancel;
        const select = fields.querySelector('[name="service_package_id"]');
        const dedicated = select.options[select.selectedIndex]?.dataset.dedicated === '1';
        const dedicatedBox = document.getElementById('dedicated-pricing');
        const regularBox = document.getElementById('regular-price');
        dedicatedBox.hidden = !dedicated;
        regularBox.hidden = dedicated;
        dedicatedBox.querySelectorAll('input, select').forEach(el => el.disabled = !dedicated);
        dedicatedBox.querySelector('.js-cashback')?.querySelectorAll('input').forEach(el => el.disabled = true);
        regularBox.querySelectorAll('input').forEach(el => el.disabled = dedicated);
    }

    async function refresh() {
        const current = ++sequence;
        let response, json = {};
        try {
            response = await fetch(form.dataset.preview, {method: 'POST', headers: {'Accept': 'application/json'}, body: new FormData(form)});
            json = await response.json();
        } catch (e) { /* ditangani di bawah */ }
        if (current !== sequence) return;
        if (!response?.ok || !json.data) {
            box.innerHTML = '<span class="text-danger">' + esc(json.message || 'Rincian belum bisa dihitung.') + '</span>';
            submit.disabled = true;
            return;
        }
        submit.disabled = false;
        let html = '';
        json.data.items.forEach(i => {
            html += '<div class="border-bottom pb-2 mb-2"><div class="fw-semibold">' + esc(i.invoice_number || 'Tagihan baru') + ' <span class="text-muted fw-normal">· ' + esc(i.period_code) + '</span></div>'
                + '<div class="d-flex justify-content-between gap-2"><span>' + esc(i.package_before || '-') + ' → ' + (i.cancelled ? '<span class="text-danger">dibatalkan</span>' : esc(i.package_after)) + '</span>'
                + '<span class="text-nowrap">' + rupiah(i.before) + ' → <strong>' + rupiah(i.after) + '</strong></span></div>';
            if (!i.cancelled) {
                html += '<div class="text-muted">' + i.segments.map(s => date(s[0]) + ' – ' + date(s[1])).join(', ') + ' (' + i.billed_days + ' dari ' + i.period_days + ' hari) · jatuh tempo ' + date(i.due_date) + '</div>';
            }
            html += '</div>';
        });
        html += '<div class="d-flex justify-content-between fw-semibold"><span>Total</span><span>' + rupiah(json.data.total_before) + ' → ' + rupiah(json.data.total_after) + '</span></div>';
        box.innerHTML = html;
    }

    const schedule = () => { clearTimeout(timer); timer = setTimeout(refresh, 300); };
    fields?.querySelector('[name="service_package_id"]').addEventListener('change', function () {
        fields.querySelector('[name="monthly_price"]').value = this.options[this.selectedIndex].dataset.price || '';
    });
    form.addEventListener('change', function (e) {
        if (['reason', 'notify'].includes(e.target.name)) return;
        toggle();
        schedule();
    });
    form.addEventListener('input', e => { if (e.target.type === 'number') schedule(); });
    form.addEventListener('submit', function (e) {
        const text = form.dataset.request === '1' ? 'Kirim pengajuan ini ke admin?' : action() === 'cancel' ? 'Batalkan tagihan ini?' : 'Simpan koreksi layanan dan terbitkan ulang tagihannya?';
        if (!confirm(text)) e.preventDefault();
    });
    toggle();
    // Belum ada yang diubah: beri petunjuk, bukan pesan galat.
    if (form.dataset.pristine === '1' && action() === 'correct') {
        box.innerHTML = '<span class="text-muted">Ubah data layanan yang salah untuk melihat dampaknya ke tagihan.</span>';
        submit.disabled = true;
    } else {
        refresh();
    }
});
</script>
@endpush
