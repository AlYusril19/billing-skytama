@extends('layouts.app')

@section('title', 'Ubah Paket '.$service->service_number)

@section('content')

@php($rupiah = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.'))

<x-page-header title="Ubah Paket {{ $service->service_number }}" subtitle="{{ $customer->name }} ({{ $customer->customer_code }})">
    <x-slot:actions>
        <x-button.cancel :href="route('customers.show', $customer)">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<div class="row g-4">
    <div class="col-lg-7">
        <x-card title="Paket Berjalan" class="mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <span class="fw-semibold h5 mb-0">{{ $service->package?->name ?? '-' }}</span>
                    <span class="text-muted d-block">{{ $rupiah($service->monthly_price) }}/bulan · tagih tgl {{ $service->billing_day ?: '-' }}
                        @if($service->bandwidthLabel()) · {{ $service->bandwidthLabel() }} @endif</span>
                </div>
                <x-status-badge type="service" :status="$service->status" />
            </div>
            @if($service->isDedicated())
                <div class="mt-3">@include('customer-services._price-breakdown', ['breakdown' => $service->priceBreakdown()])</div>
            @endif
        </x-card>

        @if($scheduled)
            <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2" role="status">
                <div>
                    <strong>{{ $scheduled->directionLabel() }} terjadwal:</strong>
                    {{ $scheduled->to_package_name }} ({{ $rupiah($scheduled->to_price) }}/bulan) mulai
                    {{ $scheduled->effective_date->format('d/m/Y') }}.
                </div>
                <form action="{{ route('customers.services.package-changes.cancel', [$customer, $service, $scheduled]) }}" method="POST"
                      onsubmit="return confirm('Batalkan jadwal {{ strtolower($scheduled->directionLabel()) }} ke {{ $scheduled->to_package_name }}?')">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-danger">Batalkan Jadwal</button>
                </form>
            </div>
        @elseif($service->status !== 'active')
            <div class="alert alert-info" role="status">Paket hanya bisa diubah untuk layanan berstatus <strong>aktif</strong>.</div>
        @else
            @if($errors->any())
                <div class="alert alert-danger" role="alert">
                    <strong>Paket belum bisa diubah.</strong>
                    <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            <form action="{{ route('customers.services.change-package.store', [$customer, $service]) }}" method="POST" id="change-package-form" novalidate>
                @csrf
                <x-card title="Paket Baru" class="mb-4">
                    <x-form.select name="service_package_id" label="Paket" required>
                        <option value="">-- Pilih Paket --</option>
                        @foreach($packages as $package)
                            <option value="{{ $package->id }}" data-price="{{ (float) $package->monthly_price }}"
                                    data-type="{{ $package->catalog?->service_type ?? 'broadband' }}"
                                    @selected((string) old('service_package_id') === (string) $package->id)>
                                {{ $package->name }} — {{ $package->download_speed }}/{{ $package->upload_speed }} Mbps — {{ $rupiah($package->monthly_price) }}
                                @if($package->id === $service->service_package_id) (paket saat ini) @endif
                            </option>
                        @endforeach
                    </x-form.select>

                    @php($targetDedicated = (bool) $packages->firstWhere('id', (int) old('service_package_id'))?->catalog?->isDedicated())
                    @include('customer-services._dedicated-pricing', [
                        'id' => 'dedicated-pricing',
                        'hidden' => ! $targetDedicated,
                        'pricing' => $service->base_price !== null ? [
                            'base_price' => '', 'components' => $service->price_components,
                            'bandwidth_down' => '', 'bandwidth_up' => '',
                        ] : null,
                        'showCashback' => false,
                    ])

                    <div class="row">
                        <div class="col-md-6" id="regular-price">
                            <x-form.input type="number" name="monthly_price" label="Harga Bulanan Baru (Rp)" min="0" step="1000"
                                          :value="old('monthly_price')" help="Kosong = harga paket. Isi bila harga khusus." />
                        </div>
                        <div class="col-md-6">
                            <x-form.input type="date" name="effective_date" label="Tanggal Efektif Upgrade"
                                          :value="old('effective_date', now()->format('Y-m-d'))" :max="now()->format('Y-m-d')"
                                          help="Untuk upgrade. Downgrade selalu mulai siklus berikutnya." />
                        </div>
                    </div>
                    <x-form.textarea name="notes" label="Catatan" rows="2">{{ old('notes') }}</x-form.textarea>

                    {{-- Rincian dihitung server dengan aturan yang sama seperti saat disimpan. --}}
                    <div id="package-change-preview" class="border rounded p-3 small" aria-live="polite"
                         data-url="{{ route('customers.services.change-package.preview', [$customer, $service]) }}">
                        <span class="text-muted">Pilih paket untuk melihat dampaknya ke tagihan.</span>
                    </div>
                </x-card>

                <div class="d-flex justify-content-end gap-2 mb-4">
                    <x-button.cancel :href="route('customers.show', $customer)" />
                    <button type="submit" class="btn btn-primary"><i class="bx bx-transfer-alt me-1" aria-hidden="true"></i>Simpan Ubah Paket</button>
                </div>
            </form>
        @endif
    </div>

    <div class="col-lg-5">
        <x-card title="Aturan" class="mb-4">
            <ul class="small mb-0 ps-3">
                <li><strong>1 customer = 1 layanan.</strong> Ganti kecepatan lewat ubah paket, bukan tambah layanan.</li>
                @if($prorateEnabled)
                <li><strong>Upgrade</strong> berlaku pada tanggal efektif. Tagihan siklus berjalan dihitung ulang: hari sebelum tanggal efektif harga lama, sisanya harga baru. Bila tagihan sudah lunas, selisihnya menjadi sisa tagihan.</li>
                @else
                <li><strong>Upgrade</strong> berlaku mulai siklus berikutnya (prorata nonaktif di Konfigurasi).</li>
                @endif
                <li><strong>Downgrade</strong> berlaku mulai siklus berikutnya. Siklus berjalan tetap harga lama (sudah dibayar di muka, tanpa refund).</li>
                <li>Profile PPPoE / limit kecepatan di router diubah manual sesuai paket baru.</li>
                <li><strong>Dedicated / mitra:</strong> isi harga pokok kesepakatan baru dan bandwidth baru; total (pokok + admin + BHP USO) menjadi harga bulanan baru dengan aturan upgrade/downgrade yang sama.</li>
            </ul>
        </x-card>

        <x-card title="Riwayat Ubah Paket">
            @forelse($history as $change)
                <div class="border-bottom py-2 small">
                    <div class="d-flex justify-content-between">
                        <span class="fw-semibold">{{ $change->directionLabel() }}: {{ $change->from_package_name }} → {{ $change->to_package_name }}</span>
                        <span class="badge bg-label-{{ ['scheduled' => 'warning', 'applied' => 'success', 'cancelled' => 'secondary'][$change->status] ?? 'secondary' }}">{{ $change->statusLabel() }}</span>
                    </div>
                    <span class="text-muted d-block">
                        @if($change->from_speed || $change->to_speed){{ $change->from_speed ?? '-' }} → {{ $change->to_speed ?? '-' }} · @endif
                        {{ $rupiah($change->from_price) }} → {{ $rupiah($change->to_price) }} · efektif {{ $change->effective_date->format('d/m/Y') }}
                        · {{ $change->creator?->name ?? 'Sistem' }}
                    </span>
                    @foreach($change->billing_adjustments ?? [] as $adjustment)
                        <span class="text-muted d-block">{{ $adjustment['invoice_number'] }}: {{ $rupiah($adjustment['before']) }} → {{ $rupiah($adjustment['after']) }}</span>
                    @endforeach
                    @if($change->notes)<span class="d-block">{{ $change->notes }}</span>@endif
                </div>
            @empty
                <p class="text-muted small mb-0">Belum ada perubahan paket.</p>
            @endforelse
        </x-card>
    </div>
</div>

@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const box = document.getElementById('package-change-preview');
    if (!box) return;
    const form = box.closest('form');
    const field = name => form.querySelector('[name="' + name + '"]');
    const rupiah = v => 'Rp ' + Math.round(Number(v)).toLocaleString('id-ID');
    const date = v => new Date(v + 'T00:00:00').toLocaleDateString('id-ID', {day: '2-digit', month: 'short', year: 'numeric'});
    const escape = s => String(s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    let timer;

    async function refresh() {
        if (!field('service_package_id').value) return;
        const body = new FormData(form);
        const response = await fetch(box.dataset.url, {method: 'POST', headers: {'Accept': 'application/json'}, body});
        const json = await response.json().catch(() => ({}));
        if (!response.ok) {
            box.innerHTML = '<span class="text-danger">' + escape(json.message || 'Rincian belum bisa dihitung.') + '</span>';
            return;
        }
        const d = json.data;
        let html = `<div class="fw-semibold mb-1">${escape(d.direction_label)} ke ${escape(d.to_package.name)} · ${rupiah(d.to_price)}/bulan</div>`
            + `<div class="mb-2">${d.immediate ? 'Berlaku' : 'Dijadwalkan'} mulai <strong>${date(d.effective_date)}</strong>.</div>`;
        if (d.billings.length === 0) {
            html += '<div class="text-muted">Tidak ada tagihan terbit yang berubah; harga baru dipakai saat generate berikutnya.</div>';
        }
        d.billings.forEach(b => {
            html += `<div class="border-top pt-2 mt-2"><div class="d-flex justify-content-between"><span>${escape(b.invoice_number)} · ${date(b.period_start)} – ${date(b.period_end)}</span>`
                + `<span>${rupiah(b.subscription_before)} → <strong>${rupiah(b.subscription_after)}</strong></span></div>`;
            (b.pieces || []).forEach(p => {
                html += `<div class="text-muted">${date(p.start)} – ${date(p.end)}: ${p.days} hari × ${rupiah(p.price)} ≈ ${rupiah(p.amount)}</div>`;
            });
            html += `<div class="text-muted">Selisih ${b.difference >= 0 ? '+' : ''}${rupiah(b.difference)}${b.status === 'paid' && b.difference > 0 ? ' (tagihan lunas → selisih menjadi sisa tagihan)' : ''}</div></div>`;
        });
        box.innerHTML = html;
    }

    const schedule = () => { clearTimeout(timer); timer = setTimeout(refresh, 300); };
    const dedicatedBox = document.getElementById('dedicated-pricing');
    const regularBox = document.getElementById('regular-price');
    function toggleDedicated() {
        const option = field('service_package_id').options[field('service_package_id').selectedIndex];
        const dedicated = ['dedicated', 'mitra'].includes(option?.dataset.type);
        dedicatedBox.hidden = !dedicated;
        regularBox.hidden = dedicated;
        dedicatedBox.querySelectorAll('input, select').forEach(el => el.disabled = !dedicated);
        regularBox.querySelectorAll('input').forEach(el => el.disabled = dedicated);
        dedicatedBox.querySelector('.js-cashback')?.querySelectorAll('input').forEach(el => el.disabled = true);
    }
    field('service_package_id').addEventListener('change', function () {
        const option = this.options[this.selectedIndex];
        field('monthly_price').placeholder = option.dataset.price ? Math.round(option.dataset.price) : '';
        toggleDedicated();
        schedule();
    });
    dedicatedBox.addEventListener('change', schedule);
    toggleDedicated();
    ['monthly_price', 'effective_date'].forEach(name => field(name).addEventListener('change', schedule));
    field('monthly_price').addEventListener('input', schedule);
    schedule();
});
</script>
@endpush
