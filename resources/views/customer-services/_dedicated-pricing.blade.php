{{--
    Rincian harga dedicated / mitra (harga kesepakatan sales).
    Variabel: $pricing (['base_price','components','bandwidth_down','bandwidth_up'] atau null = bawaan),
              $showCashback (bool, awal tampil), $cashback (['amount','day']), $id (id pembungkus), $hidden (bool),
              $internet (mode mitra: ['price_per_mbps','default','editing']) — harga internet per Mbps & tanggal berlaku,
              $mitra (bool): form mitra reseller — harga pokok hanya simulasi (diisi tiap bulan saat buat invoice).
    Rumus sama dengan DedicatedPricing (server menghitung ulang saat disimpan):
    komponen persen dibulatkan ke rupiah; dasar = harga pokok / subtotal / komponen di atasnya.
--}}
@php
    $defaults = app(\App\Services\CustomerService\DedicatedPricing::class)->defaults();
    $components = old('price_components', $pricing['components'] ?? $defaults);
    $components = array_values(array_pad((array) $components, max(3, count((array) $components) + 1), ['name' => '', 'type' => 'percent', 'value' => '', 'basis' => 'base', 'key' => '']));
@endphp
<div id="{{ $id }}" class="js-dedicated-pricing" @if($hidden ?? false) hidden @endif>
    <div class="row">
        <div class="col-md-4">
            @if($mitra ?? false)
                <label class="form-label" for="{{ $id }}-simulate">Simulasi Pokok Tagihan (Rp)</label>
                <input type="number" id="{{ $id }}-simulate" class="form-control js-base" min="0" step="1000" value="{{ $pricing['simulate'] ?? 5000000 }}">
                <div class="form-text">Hanya contoh hitungan, tidak disimpan. Pokok tagihan asli diisi tiap bulan saat membuat invoice; biaya admin & BHP USO masuk tagihan internet.</div>
            @else
                <x-form.input type="number" name="base_price" label="Harga Pokok Kesepakatan (Rp)" min="0" step="1000" required class="js-base"
                              :value="$pricing['base_price'] ?? ''" help="Hasil kesepakatan sales; harga paket hanya acuan." />
            @endif
        </div>
        <div class="col-md-4">
            <x-form.input type="number" name="bandwidth_down" label="Bandwidth Download (Mbps)" min="1" :required="$mitra ?? false"
                          :value="$pricing['bandwidth_down'] ?? ''" :help="($mitra ?? false) ? 'Kapasitas yang diambil mitra, mis. 300.' : 'Kosongkan bila sama dengan paket.'" />
        </div>
        <div class="col-md-4">
            <x-form.input type="number" name="bandwidth_up" label="Bandwidth Upload (Mbps)" min="1"
                          :value="$pricing['bandwidth_up'] ?? ''" />
        </div>
    </div>

    <p class="form-label mb-1">Komponen harga</p>
    <div class="table-responsive mb-2">
        <table class="table table-sm align-middle mb-0">
            <thead>
                <tr><th scope="col">Nama</th><th scope="col">Jenis</th><th scope="col">Nilai</th><th scope="col">Dihitung dari</th><th scope="col" class="text-end">Nominal</th></tr>
            </thead>
            <tbody>
            @foreach($components as $i => $c)
                <tr class="js-component">
                    <td>
                        <input type="hidden" name="price_components[{{ $i }}][key]" value="{{ $c['key'] ?? '' }}">
                        <input type="text" class="form-control form-control-sm" name="price_components[{{ $i }}][name]" value="{{ $c['name'] ?? '' }}"
                               maxlength="60" placeholder="mis. Biaya admin" aria-label="Nama komponen {{ $i + 1 }}">
                    </td>
                    <td>
                        <select class="form-select form-select-sm" name="price_components[{{ $i }}][type]" aria-label="Jenis komponen {{ $i + 1 }}">
                            <option value="percent" @selected(($c['type'] ?? 'percent') === 'percent')>Persen (%)</option>
                            <option value="fixed" @selected(($c['type'] ?? '') === 'fixed')>Nominal (Rp)</option>
                        </select>
                    </td>
                    <td><input type="number" step="any" min="0" class="form-control form-control-sm" name="price_components[{{ $i }}][value]"
                               value="{{ $c['value'] ?? '' }}" aria-label="Nilai komponen {{ $i + 1 }}"></td>
                    <td>
                        <select class="form-select form-select-sm" name="price_components[{{ $i }}][basis]" aria-label="Dasar komponen {{ $i + 1 }}">
                            <option value="base" @selected(($c['basis'] ?? 'base') === 'base')>Harga pokok</option>
                            <option value="subtotal" @selected(($c['basis'] ?? '') === 'subtotal')>Subtotal di atasnya</option>
                            @foreach(array_slice($components, 0, $i) as $prev)
                                @if(filled($prev['key'] ?? null))
                                    <option value="{{ $prev['key'] }}" @selected(($c['basis'] ?? '') === $prev['key'])>{{ $prev['name'] }}</option>
                                @endif
                            @endforeach
                        </select>
                    </td>
                    <td class="text-end text-nowrap js-amount">-</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot>
                <tr class="fw-semibold"><td colspan="4">{{ ($mitra ?? false) ? 'Total invoice (simulasi)' : 'Total tagihan per bulan' }}</td><td class="text-end text-nowrap js-total">-</td></tr>
            </tfoot>
        </table>
    </div>
    <p class="form-text mb-3">
        @if($mitra ?? false)
            Tarif mitra ini: biaya admin & BHP USO dihitung dari harga pokok (bawaan dari Konfigurasi → Layanan, bisa beda per mitra);
            baris kosong diabaikan. Tanpa PPN. Invoice tiap bulan = harga pokok bulan itu + komponen di atas.
        @else
            Bawaan: biaya admin & BHP USO dari harga pokok (tarif di Konfigurasi → Layanan). Ubah persen per pelanggan bila berbeda;
            baris kosong diabaikan. Tanpa PPN. Total inilah yang ditagih setiap bulan (prorata mengikuti aturan biasa).
        @endif
    </p>
    @error('price_components')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
    @foreach($errors->get('price_components.*') as $messages)
        <div class="text-danger small mb-2">{{ implode(' ', $messages) }}</div>
    @endforeach

    <div class="js-cashback border rounded p-3 mb-3" @unless($showCashback ?? false) hidden @endunless>
        <p class="fw-semibold mb-1">Cashback mitra (revenue share)</p>
        @if($mitra ?? false)
            <p class="form-text mt-0">Tiap bulan dibuat dua invoice: <strong>tagihan internet</strong> (harga/Mbps × bandwidth, prorata per hari bila bandwidth berubah,
                dipotong jam gangguan, ditambah biaya admin & BHP USO dari pokok) dan <strong>tagihan pokok</strong>.
                Cashback = tagihan pokok − tagihan internet; dokumen Revenue Share dibuat saat keduanya lunas.</p>
        @else
            <p class="form-text mt-0">Tidak masuk invoice tagihan. Setelah tagihan mitra lunas dibuat dokumen Revenue Share terpisah yang dicairkan admin.</p>
        @endif
        <div class="row">
            @if($mitra ?? false)
                <div class="col-md-6">
                    <x-form.input type="number" name="price_per_mbps" label="Harga Internet per Mbps / bulan (Rp)" min="0" step="1"
                                  :value="$internet['price_per_mbps'] ?? ''"
                                  :help="'Kosong = bawaan Konfigurasi (Rp '.number_format((float) ($internet['default'] ?? 0), 0, ',', '.').').'" />
                </div>
                @if($internet['editing'] ?? false)
                    <div class="col-md-6">
                        <x-form.input type="date" name="effective_date" label="Berlaku Mulai" :value="today()->toDateString()"
                                      help="Tanggal berlaku bila bandwidth / harga per Mbps berubah (upgrade / downgrade). Tagihan internet bulan itu dipecah per tanggal, prorata per hari." />
                    </div>
                    <div class="col-md-6">
                        <x-form.input name="bandwidth_notes" label="Keterangan Perubahan" maxlength="255" placeholder="mis. Upgrade 300 → 500 Mbps" />
                    </div>
                @endif
            @else
                <div class="col-md-6">
                    <x-form.input type="number" name="cashback_amount" label="Cashback per Bulan (Rp)" min="0" step="1000"
                                  :value="$cashback['amount'] ?? ''" help="Kosong / 0 = tanpa cashback." />
                </div>
            @endif
            <div class="col-md-6">
                <x-form.input type="number" name="cashback_payout_day" label="Tanggal Cair (1–28)" min="1" max="28"
                              :value="$cashback['day'] ?? ''" help="Dicairkan pada tanggal ini berikutnya setelah tagihan lunas. Kosong = tanggal lunas." />
            </div>
        </div>
    </div>
</div>

@once
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const rupiah = v => 'Rp ' + Math.round(Number(v)).toLocaleString('id-ID');
    document.querySelectorAll('.js-dedicated-pricing').forEach(function (box) {
        const base = box.querySelector('.js-base') || box.querySelector('[name="base_price"]');
        const rows = Array.from(box.querySelectorAll('.js-component'));
        function recalc() {
            const pokok = Number(base.value || 0);
            let running = pokok;
            const amounts = {};
            rows.forEach(function (row, i) {
                const get = f => row.querySelector('[name="price_components[' + i + '][' + f + ']"]');
                const name = get('name').value.trim();
                const out = row.querySelector('.js-amount');
                if (!name) { out.textContent = '-'; return; }
                const value = Number(get('value').value || 0);
                const basis = get('basis').value;
                const key = get('key').value || name.toLowerCase().replace(/[^a-z0-9]+/g, '_');
                let amount;
                if (get('type').value === 'fixed') {
                    amount = Math.round(value * 100) / 100;
                } else {
                    const dasar = basis === 'base' ? pokok : (basis === 'subtotal' ? running : (amounts[basis] || 0));
                    amount = Math.round(dasar * value / 100);
                }
                amounts[key] = amount;
                running += amount;
                out.textContent = rupiah(amount);
            });
            box.querySelector('.js-total').textContent = rupiah(running);
            box.dispatchEvent(new CustomEvent('dedicated-total', {detail: running, bubbles: true}));
        }
        box.addEventListener('input', recalc);
        box.addEventListener('change', recalc);
        recalc();
    });
});
</script>
@endpush
@endonce
