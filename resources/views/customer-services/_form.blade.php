{{--
    Form layanan.
    - $customer terisi  → customer terkunci (dari halaman customer / edit).
    - $customer null    → pilih customer ($customers, $selectedCustomerId).
--}}
@php
    $statusLabels = [
        'pending' => 'Pending — menunggu pemasangan',
        'active' => 'Aktif — ditagih setiap periode',
        'suspended' => 'Suspend — diputus sementara',
        'terminated' => 'Diputus — berhenti berlangganan',
    ];
@endphp

@if($errors->any())
    <div class="alert alert-danger" role="alert">
        <strong>Layanan belum bisa disimpan.</strong> Periksa kembali isian yang ditandai merah.
    </div>
@endif

<p class="text-muted small mb-3">Kolom bertanda <span class="text-danger">*</span> wajib diisi.</p>

<x-card title="Pelanggan" class="mb-4">
    @if($customer)
        <div class="d-flex align-items-center gap-3">
            <span class="avatar flex-shrink-0">
                <span class="avatar-initial rounded bg-label-primary"><i class="bx bx-lock-alt" aria-hidden="true"></i></span>
            </span>
            <div>
                <span class="fw-semibold d-block">{{ $customer->name }}</span>
                <small class="text-muted">{{ $customer->customer_code }} · {{ $customer->phone }}@if($customer->village) · {{ $customer->village }}@endif</small>
            </div>
        </div>
        <p class="form-text mb-0 mt-2">Layanan ini ditambahkan untuk pelanggan di atas.</p>
    @else
        @include('collection.partials.select2')

        {{-- Satu kotak: klik lalu ketik nama / alias / kode / desa / No. HP (Select2). --}}
        <x-form.select name="customer_id" label="Pelanggan" required class="js-customer-select"
                       data-placeholder="Ketik nama, alias, kode, desa, atau No. HP…"
                       :help="$customers->isEmpty() ? 'Semua pelanggan sudah punya layanan.' : $customers->count().' pelanggan belum punya layanan.'">
            <option value=""></option>
            @foreach($customers as $option)
                <option value="{{ $option->id }}"
                        data-name="{{ $option->name }}"
                        data-alias="{{ $option->alias }}"
                        data-code="{{ $option->customer_code }}"
                        data-village="{{ $option->village }}"
                        data-phone="{{ $option->phone }}"
                        data-status="{{ \App\Models\Customer::STATUSES[$option->status] ?? $option->status }}"
                        @selected((string) old('customer_id', $selectedCustomerId) === (string) $option->id)>
                    {{ $option->displayName() }} — {{ $option->customer_code }}@if($option->village) ({{ $option->village }})@endif
                </option>
            @endforeach
        </x-form.select>

        @can('customers.create')
        <p class="form-text mb-0">
            Pelanggan belum terdaftar? <a href="{{ route('customers.create') }}">Tambah customer baru</a> terlebih dahulu.
        </p>
        @endcan
    @endif
</x-card>

<x-card title="Paket & Tagihan" class="mb-4">
    <div class="row">
        @if($service->exists && $service->status !== 'pending')
        {{-- Layanan berjalan: paket & harga diubah lewat Ubah Paket (prorata / jadwal). --}}
        <input type="hidden" name="service_package_id" value="{{ $service->service_package_id }}">
        <input type="hidden" name="monthly_price" value="{{ (float) $service->monthly_price }}">
        <div class="col-12 mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border rounded p-3">
                <div>
                    <span class="text-muted small d-block">Paket berjalan</span>
                    <span class="fw-semibold">{{ $service->package?->name ?? '-' }}</span>
                    <span class="text-muted">· Rp {{ number_format((float) $service->monthly_price, 0, ',', '.') }}/bulan</span>
                    @error('service_package_id')<div class="text-danger small">{{ $message }}</div>@enderror
                    @error('monthly_price')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                @can('services.change-package')
                    @if($service->status === 'active')
                    <a href="{{ route('customers.services.change-package', [$service->customer_id, $service]) }}" class="btn btn-sm btn-outline-primary">
                        <i class="bx bx-transfer-alt me-1" aria-hidden="true"></i>Ubah Paket
                    </a>
                    @endif
                @endcan
            </div>
            <p class="form-text mb-0">Upgrade dihitung prorata selisih di tagihan berjalan; downgrade berlaku mulai siklus berikutnya.</p>
        </div>
        @if($service->isDedicated())
            <div class="col-12 mb-3">
                @include('customer-services._price-breakdown', ['breakdown' => $service->priceBreakdown(), 'title' => 'Rincian harga kesepakatan'])
            </div>
        @endif
        @else
        <div class="col-12">
            <x-form.select name="service_package_id" label="Paket Layanan" required>
                <option value="">-- Pilih Paket --</option>
                @foreach($packages as $package)
                    <option value="{{ $package->id }}"
                            data-type="{{ $package->catalog?->service_type ?? 'broadband' }}"
                            data-price="{{ $package->monthly_price }}"
                            data-installation="{{ $package->installation_fee }}"
                            @selected((string) old('service_package_id', $service->service_package_id) === (string) $package->id)>
                        {{ $package->name }} — {{ $package->download_speed }}/{{ $package->upload_speed }} Mbps — Rp {{ number_format((float) $package->monthly_price, 0, ',', '.') }}
                    </option>
                @endforeach
            </x-form.select>
        </div>

        @php
            $selectedPackage = $packages->firstWhere('id', (int) old('service_package_id', $service->service_package_id));
            $dedicatedSelected = (bool) $selectedPackage?->catalog?->isDedicated();
        @endphp
        <div class="col-md-6" id="regular-price" @if($dedicatedSelected) hidden @endif>
            <x-form.input type="number" name="monthly_price" label="Harga Bulanan (Rp)" min="0" step="1000"
                          :value="$service->monthly_price !== null ? (float) $service->monthly_price : ''" required
                          help="Terisi otomatis dari paket; boleh diubah (mis. harga khusus)." />
        </div>
        <div class="col-12">
            @include('customer-services._dedicated-pricing', [
                'id' => 'dedicated-pricing',
                'hidden' => ! $dedicatedSelected,
                'pricing' => $service->base_price !== null ? [
                    'base_price' => (float) $service->base_price, 'components' => $service->price_components,
                    'bandwidth_down' => $service->bandwidth_down, 'bandwidth_up' => $service->bandwidth_up,
                ] : null,
                'showCashback' => false, // cashback hanya untuk mitra reseller (menu Mitra Reseller)
                'cashback' => ['amount' => $service->cashback_amount !== null ? (float) $service->cashback_amount : '', 'day' => $service->cashback_payout_day],
            ])
        </div>
        @endif
        <div class="col-md-6">
            <x-form.input type="number" name="installation_fee" label="Biaya Instalasi (Rp)" min="0" step="1000"
                          :value="$service->installation_fee !== null ? (float) $service->installation_fee : ''" />
        </div>
    </div>
</x-card>

<x-card title="Jadwal" class="mb-4">
    <div class="row">
        <div class="col-md-4">
            <x-form.input type="date" name="activation_date" label="Tanggal Aktivasi" required
                          :value="$service->activation_date?->format('Y-m-d') ?? now()->format('Y-m-d')" />
        </div>
        <div class="col-md-4">
            <x-form.input type="date" name="billing_start_date" label="Mulai Ditagih" required
                          :value="$service->billing_start_date?->format('Y-m-d') ?? now()->format('Y-m-d')"
                          help="Layanan ikut generate billing mulai periode bulan ini." />
        </div>
        <div class="col-md-4">
            <x-form.input type="number" name="billing_day" label="Tanggal Tagih (1–31)" min="1" max="31" required
                          :value="$service->billing_day ?: now()->day"
                          help="Dipakai bila mode penagihan per layanan." />
        </div>
        <div class="col-md-6">
            @if($service->exists && $service->billings()->exists())
                <input type="hidden" name="billing_term" value="{{ $service->billing_term }}">
                <p class="form-label mb-1">Aturan Bayar</p>
                <p class="mb-1 fw-semibold">{{ $service->billingTermLabel() }}</p>
                <p class="form-text">Tidak bisa diubah karena layanan sudah punya tagihan.</p>
            @else
                <x-form.select name="billing_term" label="Aturan Bayar" :options="\App\Models\CustomerService::BILLING_TERMS" :placeholder="null"
                               :selected="$service->billing_term ?: 'prepaid'" required
                               help="Bayar di awal: tagihan tgl 5 Nov untuk pemakaian 5 Nov–4 Des. Bayar di akhir (aturan lama): tagihan tgl 5 Des untuk pemakaian 5 Nov–4 Des." />
            @endif
        </div>
        <div class="col-md-6">
            <x-form.select name="status" label="Status" :options="$statusLabels" :placeholder="null"
                           :selected="$service->status ?: 'pending'" required
                           :help="$service->exists && $service->isNetworkMapped() ? 'Terhubung ke PPPoE: suspend / aktifkan kembali lewat Review Suspend atau Review Restore.' : null" />
        </div>
        <div class="col-12">
            <x-form.textarea name="notes" label="Catatan">{{ $service->notes }}</x-form.textarea>
        </div>
    </div>
</x-card>

{{-- Tagihan awal: hanya bila prorata aktif, untuk layanan baru / pending yang diaktifkan. --}}
@if(app(\App\Services\Billing\BillingCycleService::class)->prorateEnabled() && (! $service->exists || $service->status === 'pending'))
@can('services.first-billing')
<x-card title="Tagihan Awal" subtitle="Berlaku saat status Aktif disimpan. Prorata dihitung dari tanggal aktivasi s/d sehari sebelum tanggal tagihan berikutnya." class="mb-4" id="first-billing-card">
    <fieldset>
        <legend class="visually-hidden">Kebijakan tagihan awal</legend>
        {{-- "Mulai bulan berikutnya (tanpa prorata)" disembunyikan sementara (HIDDEN_FIRST_BILLING_POLICIES). --}}
        @foreach(\App\Models\CustomerService::availableFirstBillingPolicies() as $value => $label)
            <div class="form-check">
                <input class="form-check-input" type="radio" name="first_billing_policy" id="policy-{{ $value }}" value="{{ $value }}"
                       @checked(old('first_billing_policy', 'prorate_only') === $value)>
                <label class="form-check-label" for="policy-{{ $value }}">
                    {{ $label }}
                    <small class="text-muted d-block">
                        @switch($value)
                            @case('prorate_only') Tagihan prorata bulan berjalan dibuat sekarang. @break
                            @case('prorate_next') Tagihan prorata + tagihan bulan berikutnya dibuat sekarang (2 invoice). @break
                            @default Hari sebelum tanggal tagihan berikutnya tidak ditagih; tagihan bulan berikutnya dibuat sekarang.
                        @endswitch
                    </small>
                </label>
            </div>
        @endforeach
    </fieldset>

    {{-- Rincian dihitung server (aturan siklus & prorata yang sama dengan saat disimpan). --}}
    <div id="first-billing-preview" class="border rounded p-3 mt-3 small" aria-live="polite"
         data-url="{{ route('first-billing.preview') }}">
        <span class="text-muted">Isi tanggal aktivasi & harga untuk melihat rincian tagihan awal.</span>
    </div>

    @can('payments.create')
    <hr>
    <div class="form-check mb-2">
        <input class="form-check-input" type="checkbox" name="initial_payment" value="1" id="initial_payment" @checked(old('initial_payment'))>
        <label class="form-check-label" for="initial_payment">Pembayaran awal diterima sekarang (semua tagihan awal di atas langsung dilunasi)</label>
        @error('initial_payment')<div class="text-danger small mt-1" role="alert">{{ $message }}</div>@enderror
    </div>
    <div class="row">
        <div class="col-md-4">
            <x-form.input type="date" name="initial_payment_date" label="Tanggal bayar" :value="old('initial_payment_date', now()->toDateString())" :max="now()->toDateString()" />
        </div>
        <div class="col-md-4">
            <x-form.select name="initial_payment_method" label="Metode" :options="\App\Models\Payment::METHODS" :selected="old('initial_payment_method', 'cash')" :placeholder="null" />
        </div>
        <div class="col-md-4">
            <x-form.input name="initial_payment_reference" label="No. Referensi" :value="old('initial_payment_reference')" />
        </div>
    </div>
    @endcan
</x-card>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const box = document.getElementById('first-billing-preview');
    const form = box.closest('form');
    const field = name => form.querySelector('[name="' + name + '"]');
    const rupiah = v => 'Rp ' + Math.round(Number(v)).toLocaleString('id-ID');
    const date = v => new Date(v + 'T00:00:00').toLocaleDateString('id-ID', {day: '2-digit', month: 'short', year: 'numeric'});
    let timer;

    async function refresh() {
        const policy = form.querySelector('input[name="first_billing_policy"]:checked');
        const body = new FormData();
        body.append('_token', field('_token').value);
        body.append('activation_date', field('activation_date').value);
        body.append('monthly_price', field('monthly_price').value || 0);
        body.append('billing_day', field('billing_day').value || '');
        body.append('first_billing_policy', policy ? policy.value : 'prorate_only');

        const response = await fetch(box.dataset.url, {method: 'POST', headers: {'Accept': 'application/json'}, body});
        if (!response.ok) {
            box.innerHTML = '<span class="text-muted">Isi tanggal aktivasi & harga untuk melihat rincian tagihan awal.</span>';
            return;
        }
        const data = (await response.json()).data;
        const rows = Object.values(data.components).map(c =>
            `<div class="d-flex justify-content-between border-bottom py-1"><span>${c.label} · ${c.period_code}<br>`
            + `<span class="text-muted">${date(c.start)} – ${date(c.end)} (${c.days} dari ${c.period_days} hari)</span></span>`
            + `<strong>${rupiah(c.amount)}</strong></div>`).join('');
        box.innerHTML = rows + `<div class="d-flex justify-content-between pt-2 fw-semibold"><span>Total tagihan awal</span><span>${rupiah(data.total)}</span></div>`;
    }

    const schedule = () => { clearTimeout(timer); timer = setTimeout(refresh, 300); };
    ['activation_date', 'monthly_price', 'billing_day', 'service_package_id'].forEach(name => field(name)?.addEventListener('change', schedule));
    field('monthly_price')?.addEventListener('input', schedule);
    form.querySelectorAll('input[name="first_billing_policy"]').forEach(el => el.addEventListener('change', schedule));
    schedule();

    // Bayar di akhir: tidak ada tagihan awal (pemakaian pertama ditagih di tanggal tagih berikutnya).
    const term = field('billing_term');
    const card = document.getElementById('first-billing-card');
    const toggleCard = () => { if (term && card) card.hidden = term.value === 'postpaid'; };
    term?.addEventListener('change', toggleCard);
    toggleCard();
});
</script>
@endpush
@endcan
@endif

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Harga otomatis dari paket yang dipilih.
    const packageSelect = document.getElementById('service_package_id');
    const monthlyPrice = document.getElementById('monthly_price');
    const installationFee = document.getElementById('installation_fee');

    // Dedicated / mitra: harga dari harga pokok kesepakatan + komponen (bukan harga paket).
    const dedicatedBox = document.getElementById('dedicated-pricing');
    const regularBox = document.getElementById('regular-price');
    function toggleDedicated() {
        if (!packageSelect || !dedicatedBox) return;
        const type = packageSelect.options[packageSelect.selectedIndex]?.dataset.type || 'broadband';
        const dedicated = type === 'dedicated' || type === 'mitra';
        dedicatedBox.hidden = !dedicated;
        if (regularBox) regularBox.hidden = dedicated;
        dedicatedBox.querySelectorAll('input, select').forEach(el => el.disabled = !dedicated);
        regularBox?.querySelectorAll('input').forEach(el => el.disabled = dedicated);
        const cashback = dedicatedBox.querySelector('.js-cashback');
        if (cashback) {
            cashback.hidden = true;
            cashback.querySelectorAll('input').forEach(el => el.disabled = type !== 'mitra');
        }
    }
    // Pratinjau tagihan awal memakai total dedicated.
    dedicatedBox?.addEventListener('dedicated-total', function (e) {
        if (monthlyPrice && !dedicatedBox.hidden) {
            monthlyPrice.value = Math.round(e.detail * 100) / 100;
            monthlyPrice.dispatchEvent(new Event('change'));
        }
    });

    if (packageSelect && monthlyPrice && installationFee) {
        packageSelect.addEventListener('change', function () {
            const option = this.options[this.selectedIndex];
            if (option.dataset.price) monthlyPrice.value = Math.round(option.dataset.price);
            installationFee.value = Math.round(option.dataset.installation || 0);
            toggleDedicated();
        });
    }
    toggleDedicated();

    // Pilih pelanggan: satu kotak Select2 dengan pencarian & tampilan kartu kecil.
    const customerSelect = document.querySelector('select.js-customer-select');
    if (customerSelect && window.jQuery && jQuery.fn.select2) {
        const esc = (s) => String(s || '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const card = function (item, compact) {
            if (!item.id) return item.text;
            const d = item.element.dataset;
            const title = esc(d.name) + (d.alias ? ' <span class="text-muted fw-normal">(' + esc(d.alias) + ')</span>' : '');
            if (compact) return jQuery('<span>' + title + ' <small class="text-muted">· ' + esc(d.code) + (d.village ? ' · ' + esc(d.village) : '') + '</small></span>');
            return jQuery('<div class="d-flex justify-content-between gap-2"><div><div class="fw-semibold">' + title + '</div>'
                + '<small class="text-muted">' + esc(d.code) + (d.village ? ' · ' + esc(d.village) : '') + (d.phone ? ' · ' + esc(d.phone) : '') + '</small></div>'
                + '<span class="badge bg-label-secondary align-self-center">' + esc(d.status) + '</span></div>');
        };
        jQuery(customerSelect).select2({
            theme: 'bootstrap-5',
            width: '100%',
            language: 'id',
            placeholder: customerSelect.dataset.placeholder,
            allowClear: true,
            minimumResultsForSearch: 0,
            templateResult: (item) => card(item, false),
            templateSelection: (item) => card(item, true),
            // Cari di nama KTP, alias, kode, desa, dan No. HP (tanpa peduli huruf besar).
            matcher: function (params, data) {
                const term = (params.term || '').trim().toLowerCase();
                if (!term || !data.id) return term ? null : data;
                const d = data.element.dataset;
                const hay = [d.name, d.alias, d.code, d.village, d.phone].join(' ').toLowerCase();
                return term.split(/\s+/).every((w) => hay.includes(w)) ? data : null;
            },
        });
        // Langsung fokus ke kotak pencarian saat dropdown dibuka.
        jQuery(customerSelect).on('select2:open', () => document.querySelector('.select2-container--open .select2-search__field')?.focus());
    }
});
</script>
@endpush
