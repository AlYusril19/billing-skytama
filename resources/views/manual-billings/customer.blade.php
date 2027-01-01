@extends('layouts.app')

@section('title', 'Tagihan Manual '.$customer->name)

@section('content')

<x-page-header :title="'Tagihan Manual: '.$customer->displayName()"
               subtitle="{{ $customer->customer_code }} · Centang bulan yang salah, lalu isi sesuai data sebenarnya.">
    <x-slot:actions>
        <a href="{{ route('customers.billing-history', $customer) }}" class="btn btn-outline-secondary">Riwayat Pelanggan</a>
        <x-button.cancel :href="route('manual-billings.index')">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

@if($closed)
    <div class="alert alert-warning" role="status">{{ $closed }}</div>
@elseif($pending)
    <div class="alert alert-warning" role="status">
        Pengajuan dari {{ $pending->requester?->name ?? '-' }} masih menunggu persetujuan. <a href="{{ route('manual-billings.index') }}" class="alert-link">Lihat pengajuan</a>
    </div>
@endif
@if($errors->any())
    <div class="alert alert-danger" role="alert">
        @foreach(array_unique($errors->all()) as $message)<div>{{ $message }}</div>@endforeach
    </div>
@endif

@php($locked = $closed || $pending)
<form action="{{ route('manual-billings.store', $customer) }}" method="POST" id="manual-form" novalidate>
    @csrf
    @forelse($services as $s => ['service' => $service, 'months' => $months])
        <x-card :title="$service->service_number.' · '.($service->package?->name ?? '-')"
                :subtitle="'Harga sekarang Rp '.number_format((float) $service->monthly_price, 0, ',', '.').' / bulan'" class="mb-4">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0 manual-months">
                    <caption class="visually-hidden">Tagihan per bulan layanan {{ $service->service_number }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">Bulan</th>
                            <th scope="col">Di web sekarang</th>
                            <th scope="col">Yang benar</th>
                            <th scope="col">Nominal sebenarnya</th>
                            <th scope="col">Dibayar sebelum migrasi</th>
                            <th scope="col">Jatuh tempo</th>
                            <th scope="col" class="text-end">Sisa nanti</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($months as $m => $row)
                            @php($key = $s.'-'.$m)
                            @php($name = "items[$key]")
                            @php($bill = $row['billing'])
                            @php($off = $locked || $row['block'])
                            @php($on = ! $off && old("items.$key.selected"))
                            <tr data-row data-paid="{{ $row['paid'] }}">
                                <td class="text-nowrap">
                                    <div class="form-check mb-0">
                                        <input type="checkbox" class="form-check-input" id="sel-{{ $key }}" name="{{ $name }}[selected]" value="1" data-select @checked($on) @disabled($off)>
                                        <label class="form-check-label" for="sel-{{ $key }}">{{ $row['label'] }}</label>
                                    </div>
                                    <input type="hidden" name="{{ $name }}[service_id]" value="{{ $service->id }}" data-field @disabled(! $on)>
                                    <input type="hidden" name="{{ $name }}[month]" value="{{ $row['month'] }}" data-field @disabled(! $on)>
                                </td>
                                <td class="small text-nowrap">
                                    @if($bill)
                                        <a href="{{ route('billings.show', $bill) }}">@rupiah($bill->total_amount)</a>
                                        <x-status-badge type="billing" :status="$bill->status" :overdue="$bill->isOverdue()" />
                                        @if($bill->isManual())<span class="badge bg-label-secondary">Manual</span>@endif
                                        @if($row['paid'] > 0)<small class="d-block text-muted">Dibayar di web @rupiah($row['paid'])</small>@endif
                                    @else
                                        <span class="text-muted">Belum ditagih</span>
                                    @endif
                                    @if($row['block'])<small class="d-block text-danger text-wrap">{{ $row['block'] }}</small>@endif
                                </td>
                                <td>
                                    <select name="{{ $name }}[action]" class="form-select form-select-sm" style="min-width: 126px" aria-label="Tindakan {{ $row['label'] }}" data-field data-action @disabled(! $on)>
                                        <option value="set">Isi nominal</option>
                                        @if($bill && $bill->status !== 'cancelled' && $row['paid'] <= 0)
                                            <option value="cancel" @selected(old("items.$key.action") === 'cancel')>Tidak ditagih</option>
                                        @endif
                                    </select>
                                </td>
                                <td><input type="number" min="0" step="1" inputmode="numeric" name="{{ $name }}[amount]" value="{{ old("items.$key.amount", (float) $row['amount']) }}" class="form-control form-control-sm" style="min-width: 96px" aria-label="Nominal sebenarnya {{ $row['label'] }}" data-field data-set data-amount @disabled(! $on)></td>
                                <td><input type="number" min="0" step="1" inputmode="numeric" name="{{ $name }}[paid_before]" value="{{ old("items.$key.paid_before", (float) $row['paid_before']) }}" class="form-control form-control-sm" style="min-width: 96px" aria-label="Dibayar sebelum migrasi {{ $row['label'] }}" data-field data-set data-before @disabled(! $on)></td>
                                <td><input type="date" name="{{ $name }}[due_date]" value="{{ old("items.$key.due_date", $row['due_date']) }}" class="form-control form-control-sm" aria-label="Jatuh tempo {{ $row['label'] }}" style="min-width: 128px" data-field data-set @disabled(! $on)></td>
                                <td class="text-end small text-nowrap" data-result aria-live="polite">-</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>
    @empty
        <x-card><x-empty text="Pelanggan ini tidak punya layanan biasa. Invoice mitra diubah lewat menu Mitra Reseller." /></x-card>
    @endforelse

    @if($services->isNotEmpty() && ! $locked)
        <x-card title="{{ $direct ? 'Simpan perubahan' : 'Kirim pengajuan' }}">
            <ul class="small text-muted ps-3">
                <li><strong>Dibayar sebelum migrasi</strong> hanya mengurangi tagihan. Tidak masuk kas atau laporan pembayaran, tetapi dihitung di Laporan → Pendapatan Bersih pada bulan tagihannya.</li>
                <li>Pembayaran yang sudah tercatat di web tidak berubah.</li>
                <li>Pelanggan tidak dikirimi WhatsApp.</li>
            </ul>
            <div class="form-check mb-3">
                <input type="checkbox" class="form-check-input" id="excess" name="excess_to_deposit" value="1" @checked(old('excess_to_deposit'))>
                <label class="form-check-label" for="excess">Masukkan kelebihan ke saldo deposit
                    <small class="d-block text-muted">Untuk bulan yang pembayarannya di web lebih besar dari nominal sebenarnya, dan uangnya memang diterima.</small></label>
            </div>
            <x-form.textarea name="reason" label="Alasan" required rows="2" maxlength="500" placeholder="Contoh: Agustus salah input, seharusnya Rp 40.000">{{ old('reason') }}</x-form.textarea>
            <button type="submit" class="btn btn-primary" id="manual-submit" disabled>{{ $direct ? 'Simpan' : 'Ajukan' }} <span data-count>0</span> bulan</button>
        </x-card>
    @endif
</form>
@endsection

@push('styles')
<style>.manual-months th, .manual-months td { padding-left: .35rem; padding-right: .35rem; }</style>
@endpush

@push('scripts')
<script>
(function () {
    const form = document.getElementById('manual-form'), button = document.getElementById('manual-submit');
    if (!button) return;
    const rupiah = v => 'Rp ' + Number(v).toLocaleString('id-ID');

    const refresh = () => {
        let count = 0;
        form.querySelectorAll('[data-row]').forEach(row => {
            const on = row.querySelector('[data-select]').checked, out = row.querySelector('[data-result]');
            const cancel = row.querySelector('[data-action]').value === 'cancel';
            row.classList.toggle('table-active', on);
            row.querySelectorAll('[data-field]').forEach(el => el.disabled = !on || (cancel && el.hasAttribute('data-set')));
            out.classList.remove('text-danger');
            if (!on) { out.textContent = '-'; return; }
            count++;
            if (cancel) { out.textContent = 'Tidak ditagih'; return; }
            const total = (+row.querySelector('[data-amount]').value || 0) - (+row.querySelector('[data-before]').value || 0);
            const rest = total - (+row.dataset.paid);
            out.textContent = total < 0 ? 'Melebihi nominal' : rest > 0 ? rupiah(rest) : rest < 0 ? 'Lebih ' + rupiah(-rest) : 'Lunas';
            out.classList.toggle('text-danger', rest < 0);
        });
        button.disabled = count === 0;
        button.querySelector('[data-count]').textContent = count;
    };
    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);
    refresh();
})();
</script>
@endpush
