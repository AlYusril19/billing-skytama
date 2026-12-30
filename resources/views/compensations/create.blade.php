@extends('layouts.app')

@section('title', 'Ajukan Kompensasi')

@section('content')

<x-page-header title="Ajukan Kompensasi" subtitle="Nominal dihitung otomatis dari harga bulanan layanan. Tagihan baru terpotong setelah disetujui.">
    <x-slot:actions>
        <x-button.cancel :href="route('compensations.index')">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<form action="{{ route('compensations.store') }}" method="POST" novalidate id="compensation-form">
    @csrf
    <div class="row g-4">
        <div class="col-lg-7">
            <x-card title="Data Kompensasi">
                @include('collection.partials.select2')
                {{-- Satu kotak: klik lalu ketik (Select2), sama seperti pilih pelanggan di form layanan. --}}
                <x-form.select name="customer_service_id" label="Layanan pelanggan" required class="js-service-select"
                               data-placeholder="Ketik nama, alias, No. layanan, kode, desa, atau No. HP…">
                    <option value=""></option>
                    @foreach($services as $option)
                        <option value="{{ $option->id }}"
                                data-name="{{ $option->customer->displayName() }}"
                                data-info="{{ collect([$option->service_number, $option->customer->customer_code, $option->customer->village, $option->customer->phone])->filter()->implode(' · ') }}"
                                data-price="Rp {{ number_format((float) $option->monthly_price, 0, ',', '.') }}"
                                @selected((string) old('customer_service_id', $service?->id) === (string) $option->id)>
                            {{ $option->service_number }} · {{ $option->customer->displayName() }} · Rp {{ number_format((float) $option->monthly_price, 0, ',', '.') }}
                        </option>
                    @endforeach
                </x-form.select>

                <fieldset class="mb-3">
                    <legend class="form-label fs-6">Metode <span class="text-danger" aria-hidden="true">*</span></legend>
                    @foreach(\App\Models\CustomerCompensation::METHODS as $value => $label)
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="method" id="method-{{ $value }}" value="{{ $value }}" @checked(old('method', 'downtime') === $value)>
                            <label class="form-check-label" for="method-{{ $value }}">{{ $label }}</label>
                        </div>
                    @endforeach
                    @error('method')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </fieldset>

                <div class="row" data-method="downtime">
                    <div class="col-md-6">
                        <x-form.input type="datetime-local" name="downtime_start" label="Mulai gangguan" :value="old('downtime_start')" />
                    </div>
                    <div class="col-md-6">
                        <x-form.input type="datetime-local" name="downtime_end" label="Selesai gangguan" :value="old('downtime_end')" :max="now()->format('Y-m-d\TH:i')" />
                    </div>
                </div>

                <div class="row" data-method="percentage">
                    <div class="col-md-6">
                        <x-form.input type="number" name="percentage" label="Persentase (%)" min="0.01" max="100" step="0.01" :value="old('percentage')" />
                    </div>
                    <div class="col-md-6">
                        <x-form.select name="billing_period_id" label="Periode">
                            <option value="">-- Pilih --</option>
                            @foreach($periods as $period)
                                <option value="{{ $period->id }}" @selected((string) old('billing_period_id') === (string) $period->id)>{{ $period->code }}</option>
                            @endforeach
                        </x-form.select>
                    </div>
                </div>

                <x-form.textarea name="reason" label="Alasan" required rows="2">{{ old('reason') }}</x-form.textarea>

                <x-slot:footer>
                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-outline-primary" id="preview-button">Hitung</button>
                        <x-button.save>Ajukan</x-button.save>
                    </div>
                </x-slot:footer>
            </x-card>
        </div>

        <div class="col-lg-5">
            <x-card title="Perhitungan">
                <p class="small text-muted">
                    Downtime: harga × menit gangguan ÷ menit siklus layanan (tanggal tagihan s/d sehari sebelum tanggal tagihan berikutnya).
                    Gangguan yang melewati pergantian siklus dipecah per siklus. Persentase: harga × persen. Dibulatkan ke rupiah.
                </p>
                <div id="preview-result" aria-live="polite" class="small"></div>
            </x-card>
        </div>
    </div>
</form>

@endsection

@push('scripts')
<script>
(function () {
    const form = document.getElementById('compensation-form');
    const toggle = () => {
        const method = form.querySelector('input[name=method]:checked')?.value;
        form.querySelectorAll('[data-method]').forEach(el => el.hidden = el.dataset.method !== method);
    };
    form.querySelectorAll('input[name=method]').forEach(el => el.addEventListener('change', toggle));
    toggle();

    // Cari layanan di nama KTP, alias, No. layanan, kode, desa, dan No. HP; urutan kata bebas.
    const select = form.querySelector('.js-service-select');
    if (window.jQuery && jQuery.fn.select2) {
        const el = (tag, cls, text) => Object.assign(document.createElement(tag), {className: cls, textContent: text || ''});
        const card = (item) => {
            if (!item.id) return item.text;
            const row = el('div', 'd-flex justify-content-between gap-2'), left = el('div', '');
            left.append(el('div', 'fw-semibold', item.element.dataset.name), el('small', 'opacity-75', item.element.dataset.info));
            row.append(left, el('span', 'text-nowrap small align-self-center', item.element.dataset.price));
            return jQuery(row);
        };
        jQuery(select).select2({
            theme: 'bootstrap-5',
            width: '100%',
            language: 'id',
            placeholder: select.dataset.placeholder,
            allowClear: true,
            minimumResultsForSearch: 0,
            templateResult: card,
            matcher: (params, data) => {
                const words = (params.term || '').trim().toLowerCase().split(/\s+/).filter(Boolean);
                if (!words.length) return data;
                if (!data.id) return null;
                const hay = (data.element.dataset.name + ' ' + data.element.dataset.info).toLowerCase();
                return words.every(w => hay.includes(w)) ? data : null;
            },
        }).on('select2:open', () => document.querySelector('.select2-container--open .select2-search__field')?.focus());
    }

    const rupiah = v => 'Rp ' + Number(v).toLocaleString('id-ID');
    document.getElementById('preview-button').addEventListener('click', async () => {
        const out = document.getElementById('preview-result');
        out.textContent = 'Menghitung…';
        const response = await fetch(@json(route('compensations.preview')), {
            method: 'POST',
            headers: {'Accept': 'application/json'},
            body: new FormData(form),
        });
        const json = await response.json();
        if (!response.ok) {
            out.textContent = Object.values(json.errors || {}).flat().join(' ') || json.message;
            return;
        }
        const total = json.data.reduce((sum, row) => sum + row.amount, 0);
        out.innerHTML = json.data.map(row => `<div class="border-bottom py-1">${row.period_code} (${row.cycle_start} s/d ${row.cycle_end})`
            + (row.downtime_minutes !== undefined ? `<br>${row.downtime_minutes} menit ÷ ${row.cycle_minutes} menit` : `<br>${row.percentage}%`)
            + `<strong class="float-end">${rupiah(row.amount)}</strong></div>`).join('')
            + `<div class="pt-2 fw-semibold">Total <span class="float-end">${rupiah(total)}</span></div>`;
    });
})();
</script>
@endpush
