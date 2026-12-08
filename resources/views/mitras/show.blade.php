@extends('layouts.app')

@section('title', 'Mitra '.$service->customer->name)

@php
    $statusLabels = ['active' => 'Aktif', 'suspended' => 'Suspend', 'terminated' => 'Putus', 'pending' => 'Pending'];
    $invoiceColors = ['paid' => 'success', 'unpaid' => 'warning', 'cancelled' => 'secondary'];
    $invoiceLabels = ['paid' => 'Lunas', 'unpaid' => 'Belum lunas', 'cancelled' => 'Dibatalkan'];
    $shareColors = ['pending' => 'warning', 'paid' => 'success', 'cancelled' => 'secondary'];
    $percent = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',').'%';
    $state = $service->connection?->ipMonitorState() ?? 'not_monitored';
    $states = \App\Services\Network\ClientMonitoringService::STATES;
@endphp

@section('content')

<x-page-header :title="$service->customer->name"
               :subtitle="'Mitra Reseller · '.$service->customer->customer_code.' · '.$service->service_number.' · '.($statusLabels[$service->status] ?? $service->status)">
    <x-slot:actions>
        <x-button.cancel :href="route('mitras.index')">Daftar Mitra</x-button.cancel>
        @can('network.mapping')
            <a href="{{ route('network.dedicated.edit', $service) }}" class="btn btn-outline-primary"><i class="bx bx-pulse me-1"></i>Monitoring IP</a>
        @endcan
        @can('mitras.manage')
            <x-button.edit :href="route('mitras.edit', $service)">Ubah Data & Tarif</x-button.edit>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="row g-4 mb-4">
    <div class="col-lg-5">
        <x-card title="Data & tarif mitra" subtitle="Tarif dipakai untuk setiap invoice bulanan mitra ini.">
            <dl class="row mb-3">
                <dt class="col-6">PIC / kontak</dt>
                <dd class="col-6">{{ $service->customer->pic ?: '-' }}
                    @if($service->customer->phone)<small class="text-muted d-block">{{ $service->customer->phone }}</small>@endif</dd>
                <dt class="col-6">Bandwidth</dt><dd class="col-6">{{ $service->bandwidthLabel() ?? '-' }}</dd>
                <dt class="col-6">Harga internet</dt>
                <dd class="col-6">Rp {{ number_format((float) $service->price_per_mbps, 0, ',', '.') }} / Mbps / bulan
                    <small class="text-muted d-block">= Rp {{ number_format((float) $service->price_per_mbps * (int) $service->bandwidth_down, 0, ',', '.') }} sebulan penuh</small></dd>
                <dt class="col-6">Cashback</dt>
                <dd class="col-6">dihitung per invoice
                    <small class="text-muted d-block">{{ $service->cashback_payout_day ? 'cair tanggal '.$service->cashback_payout_day : 'cair saat lunas' }}</small></dd>
                <dt class="col-6">Monitoring IP</dt>
                <dd class="col-6">{{ $service->connection?->ip_address ?? '-' }}
                    <small class="text-muted d-block">{{ $states[$state] ?? $state }} · prioritas tinggi</small></dd>
            </dl>
            <table class="table table-sm mb-0">
                <thead><tr><th scope="col">Komponen</th><th scope="col">Tarif</th><th scope="col">Dasar</th></tr></thead>
                <tbody>
                    <tr><td>Harga pokok</td><td colspan="2" class="text-muted">diisi tiap bulan (penjualan mitra)</td></tr>
                    @forelse($components as $c)
                        <tr>
                            <td>{{ $c['name'] }}</td>
                            <td>{{ $c['type'] === 'fixed' ? 'Rp '.number_format($c['value'], 0, ',', '.') : $percent($c['value']) }}</td>
                            <td class="small text-muted">{{ \App\Services\CustomerService\DedicatedPricing::basisLabel($c, $components) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-muted">Tanpa komponen (invoice = harga pokok).</td></tr>
                    @endforelse
                </tbody>
            </table>
        </x-card>

        <x-card title="Riwayat bandwidth" subtitle="Dasar biaya internet; perubahan di tengah bulan dihitung prorata per hari." class="mt-4">
            <table class="table table-sm mb-0">
                <thead><tr><th scope="col">Berlaku</th><th scope="col">Bandwidth</th><th scope="col" class="text-end">Harga / Mbps</th><th scope="col">Keterangan</th></tr></thead>
                <tbody>
                    @forelse($service->bandwidthChanges->sortByDesc('effective_date') as $change)
                        <tr>
                            <td class="text-nowrap">{{ $change->effective_date->format('d/m/Y') }}</td>
                            <td class="text-nowrap">{{ $change->bandwidth_down }}{{ $change->bandwidth_up && $change->bandwidth_up !== $change->bandwidth_down ? '/'.$change->bandwidth_up : '' }} Mbps</td>
                            <td class="text-end">@rupiah($change->price_per_mbps)</td>
                            <td class="small">{{ $change->notes ?? '-' }}
                                @if($change->creator)<small class="text-muted d-block">{{ $change->creator->name }}</small>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-muted">Belum ada riwayat; bandwidth & harga saat ini dipakai sebulan penuh.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </x-card>
    </div>

    <div class="col-lg-7">
        @can('mitras.manage')
        <form action="{{ route('mitras.invoices.store', $service) }}" method="POST" novalidate>
            @csrf
            <x-card title="Buat invoice bulanan" subtitle="Isi harga pokok bulan ini (total penjualan mitra). Biaya admin & BHP USO dihitung otomatis sesuai tarif mitra.">
                @if($errors->any())
                    <div class="alert alert-danger" role="alert">
                        <ul class="mb-0 ps-3">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif
                <div class="row">
                    <div class="col-md-4">
                        <x-form.input type="month" name="period" label="Bulan" :value="$nextPeriod" required />
                    </div>
                    <div class="col-md-8">
                        <x-form.input type="number" name="base_price" label="Harga Pokok (Rp)" min="0" step="1" required id="mitra-base"
                                      placeholder="mis. 5000000" help="Total penjualan / pemakaian mitra bulan itu." />
                    </div>
                    <div class="col-md-4">
                        <x-form.input type="number" name="sla_downtime_hours" label="Jam Gangguan (SLA)" min="0" max="744" step="0.01"
                                      id="mitra-downtime" :value="$suggestedDowntime"
                                      help="Total jam koneksi mitra terganggu bulan itu. Memotong biaya internet." />
                        <div class="form-text mt-n2 mb-3" id="mitra-downtime-hint" aria-live="polite">Saran dari monitoring IP: {{ rtrim(rtrim(number_format($suggestedDowntime, 2, ',', '.'), '0'), ',') }} jam.</div>
                    </div>
                    <div class="col-md-4">
                        <x-form.input type="date" name="due_date" label="Jatuh Tempo" help="Kosong = aturan jatuh tempo biasa." />
                    </div>
                    <div class="col-md-4">
                        <x-form.input name="notes" label="Keterangan" maxlength="150" placeholder="mis. Penjualan November" />
                    </div>
                </div>

                <table class="table table-sm mb-3" id="mitra-preview" aria-live="polite">
                    <tbody>
                        <tr><td>Harga pokok</td><td class="text-end js-base-out">Rp 0</td></tr>
                        @foreach($components as $i => $c)
                            <tr><td>{{ $c['name'] }} <small class="text-muted">({{ $c['type'] === 'fixed' ? 'nominal' : $percent($c['value']) }})</small></td>
                                <td class="text-end js-c-{{ $i }}">Rp 0</td></tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr class="fw-semibold"><td>Total invoice</td><td class="text-end js-total-out">Rp 0</td></tr></tfoot>
                </table>

                <table class="table table-sm mb-3" id="mitra-cashback" aria-live="polite">
                    <caption class="caption-top fw-semibold text-body pb-1">Perkiraan cashback (tidak masuk invoice)</caption>
                    <tbody>
                        <tr><td>Biaya internet <small class="text-muted js-cb-detail"></small></td><td class="text-end js-cb-internet">-</td></tr>
                        <tr><td>Komponen invoice (biaya admin, BHP USO, dst.)</td><td class="text-end js-cb-components">-</td></tr>
                    </tbody>
                    <tfoot><tr class="fw-semibold"><td>Cashback = total invoice − keduanya</td><td class="text-end js-cb-amount">-</td></tr></tfoot>
                </table>

                <div class="d-flex justify-content-end">
                    <x-button.save>Buat Invoice</x-button.save>
                </div>
            </x-card>
        </form>
        @endcan
    </div>
</div>

<x-card title="Invoice mitra" class="mb-4">
    <x-table>
        <caption class="visually-hidden">Invoice mitra</caption>
        <thead>
            <tr>
                <th scope="col">Invoice</th>
                <th scope="col">Bulan</th>
                <th scope="col" class="text-end">Harga pokok</th>
                <th scope="col">Komponen</th>
                <th scope="col" class="text-end">Total</th>
                <th scope="col" class="text-end">Cashback</th>
                <th scope="col">Status</th>
                <th scope="col"><span class="visually-hidden">Aksi</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse($invoices as $invoice)
                @php($breakdown = $invoice->price_breakdown ?? [])
                <tr>
                    <td>
                        @can('billings.view')
                            <a href="{{ route('billings.show', $invoice) }}" class="fw-semibold">{{ $invoice->invoice_number }}</a>
                        @else
                            <span class="fw-semibold">{{ $invoice->invoice_number }}</span>
                        @endcan
                        <small class="text-muted d-block">jatuh tempo {{ $invoice->due_date?->format('d/m/Y') }}</small>
                    </td>
                    <td class="text-nowrap">{{ $invoice->period_start?->translatedFormat('F Y') }}</td>
                    <td class="text-end">@rupiah($breakdown['base_price'] ?? 0)</td>
                    <td class="small">
                        @foreach($breakdown['components'] ?? [] as $c)
                            {{ $c['name'] }} @rupiah($c['amount'] ?? 0)@if(! $loop->last)<br>@endif
                        @endforeach
                    </td>
                    <td class="text-end fw-semibold">@rupiah($invoice->total_amount)</td>
                    <td class="text-end">
                        @isset($breakdown['cashback'])
                            @rupiah($breakdown['cashback']['amount'] ?? 0)
                            <small class="text-muted d-block text-nowrap">internet @rupiah($breakdown['cashback']['internet_cost'] ?? 0)@if(($breakdown['cashback']['sla_downtime_hours'] ?? 0) > 0) · gangguan {{ rtrim(rtrim(number_format($breakdown['cashback']['sla_downtime_hours'], 2, ',', '.'), '0'), ',') }} jam @endif</small>
                        @else
                            -
                        @endisset
                    </td>
                    <td><span class="badge bg-label-{{ $invoiceColors[$invoice->status] ?? 'secondary' }}">{{ $invoiceLabels[$invoice->status] ?? $invoice->status }}</span></td>
                    <td class="text-end">
                        @if($invoice->status === 'unpaid' && (float) $invoice->payments_sum_amount <= 0)
                            @can('mitras.manage')
                                <details>
                                    <summary class="btn btn-sm btn-outline-secondary">Ubah nominal</summary>
                                    <form action="{{ route('mitras.invoices.update', [$service, $invoice]) }}" method="POST" class="mt-2 text-start" style="min-width: 220px">
                                        @csrf
                                        @method('PUT')
                                        <label class="form-label small" for="revise-{{ $invoice->id }}">Harga pokok baru (Rp)</label>
                                        <input type="number" min="0" step="1" required id="revise-{{ $invoice->id }}" name="base_price"
                                               class="form-control form-control-sm mb-2" value="{{ (float) ($breakdown['base_price'] ?? 0) }}">
                                        <label class="form-label small" for="revise-sla-{{ $invoice->id }}">Jam gangguan (SLA)</label>
                                        <input type="number" min="0" max="744" step="0.01" id="revise-sla-{{ $invoice->id }}" name="sla_downtime_hours"
                                               class="form-control form-control-sm mb-2" value="{{ (float) ($breakdown['cashback']['sla_downtime_hours'] ?? 0) }}">
                                        <button type="submit" class="btn btn-sm btn-primary">Simpan</button>
                                    </form>
                                </details>
                            @endcan
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8"><x-empty text="Belum ada invoice. Buat invoice bulanan dari form di atas." /></td></tr>
            @endforelse
        </tbody>
    </x-table>
    <div class="mt-3">{{ $invoices->links() }}</div>
</x-card>

<x-card title="Cashback (revenue share)" subtitle="Dibuat otomatis saat invoice mitra lunas, terpisah dari invoice.">
    <x-table>
        <caption class="visually-hidden">Revenue share mitra</caption>
        <thead><tr><th scope="col">Dokumen</th><th scope="col">Dari invoice</th><th scope="col" class="text-end">Cashback</th><th scope="col">Tanggal cair</th><th scope="col">Status</th></tr></thead>
        <tbody>
            @forelse($shares as $share)
                <tr>
                    <td>
                        @can('revenue-shares.view')
                            <a href="{{ route('revenue-shares.show', $share) }}" class="fw-semibold">{{ $share->number }}</a>
                        @else
                            {{ $share->number }}
                        @endcan
                    </td>
                    <td>{{ $share->invoice_number }}</td>
                    <td class="text-end">@rupiah($share->amount)</td>
                    <td>{{ $share->payout_date->format('d/m/Y') }}</td>
                    <td><span class="badge bg-label-{{ $shareColors[$share->status] ?? 'secondary' }}">{{ $share->statusLabel() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="5"><x-empty text="Belum ada cashback." /></td></tr>
            @endforelse
        </tbody>
    </x-table>
</x-card>

@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const components = @json($components);
    const input = document.getElementById('mitra-base');
    const table = document.getElementById('mitra-preview');
    if (!input || !table) { return; }
    const rupiah = v => 'Rp ' + Math.round(Number(v)).toLocaleString('id-ID');
    function recalc() {
        const pokok = Number(input.value || 0);
        let running = pokok;
        const amounts = {};
        components.forEach(function (c, i) {
            let amount;
            if (c.type === 'fixed') {
                amount = Number(c.value);
            } else {
                const dasar = c.basis === 'base' ? pokok : (c.basis === 'subtotal' ? running : (amounts[c.basis] || 0));
                amount = Math.round(dasar * Number(c.value) / 100);
            }
            amounts[c.key] = amount;
            running += amount;
            table.querySelector('.js-c-' + i).textContent = rupiah(amount);
        });
        table.querySelector('.js-base-out').textContent = rupiah(pokok);
        table.querySelector('.js-total-out').textContent = rupiah(running);
    }
    input.addEventListener('input', recalc);
    recalc();

    // Cashback dihitung server (riwayat bandwidth per tanggal + SLA); diminta ulang saat isian berubah.
    const period = document.querySelector('#mitra-preview').closest('form').querySelector('[name="period"]');
    const downtime = document.getElementById('mitra-downtime');
    const hint = document.getElementById('mitra-downtime-hint');
    const cb = document.getElementById('mitra-cashback');
    const url = @json(route('mitras.invoices.preview', $service));
    let timer = null, downtimeTouched = false, lastPeriod = period ? period.value : null;
    const hours = v => Number(v).toLocaleString('id-ID', {maximumFractionDigits: 2});
    function loadCashback() {
        if (!period || !period.value || !cb) { return; }
        const periodChanged = period.value !== lastPeriod;
        lastPeriod = period.value;
        const params = new URLSearchParams({period: period.value, base_price: input.value || 0});
        if (downtimeTouched || !periodChanged) { params.set('sla_downtime_hours', downtime.value || 0); }
        fetch(url + '?' + params.toString(), {headers: {'Accept': 'application/json'}})
            .then(r => r.ok ? r.json() : Promise.reject(r))
            .then(function (json) {
                const d = json.data, c = d.cashback;
                hint.textContent = 'Saran dari monitoring IP: ' + hours(d.suggested_downtime_hours) + ' jam.';
                if (periodChanged && !downtimeTouched) { downtime.value = d.suggested_downtime_hours; }
                const segs = c.segments.map(s => s.bandwidth_down + ' Mbps × ' + s.days + ' hari').join(' + ');
                cb.querySelector('.js-cb-detail').textContent = '(' + (segs || 'belum ada bandwidth') + ', SLA ' + hours(c.sla_uptime_percent) + '%)';
                cb.querySelector('.js-cb-internet').textContent = rupiah(c.internet_cost);
                cb.querySelector('.js-cb-components').textContent = rupiah(c.components_total);
                cb.querySelector('.js-cb-amount').textContent = rupiah(c.amount);
            })
            .catch(function () { cb.querySelector('.js-cb-amount').textContent = '-'; });
    }
    const schedule = () => { clearTimeout(timer); timer = setTimeout(loadCashback, 300); };
    input.addEventListener('input', schedule);
    if (period) { period.addEventListener('change', schedule); }
    if (downtime) { downtime.addEventListener('input', function () { downtimeTouched = true; schedule(); }); }
    loadCashback();
});
</script>
@endpush
