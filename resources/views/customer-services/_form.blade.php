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
        <div class="mb-2">
            <label for="customer-filter" class="form-label">Cari pelanggan</label>
            <input id="customer-filter" type="search" class="form-control" placeholder="Ketik nama, kode, atau desa untuk menyaring daftar…"
                   aria-controls="customer_id" autocomplete="off">
        </div>

        <x-form.select name="customer_id" label="Pelanggan" required size="6" :placeholder="null">
            @foreach($customers as $option)
                <option value="{{ $option->id }}"
                        data-search="{{ \Illuminate\Support\Str::lower($option->name.' '.$option->customer_code.' '.$option->village) }}"
                        @selected((string) old('customer_id', $selectedCustomerId) === (string) $option->id)>
                    {{ $option->name }} — {{ $option->customer_code }}@if($option->village) ({{ $option->village }})@endif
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
        <div class="col-12">
            <x-form.select name="service_package_id" label="Paket Layanan" required>
                <option value="">-- Pilih Paket --</option>
                @foreach($packages as $package)
                    <option value="{{ $package->id }}"
                            data-price="{{ $package->monthly_price }}"
                            data-installation="{{ $package->installation_fee }}"
                            @selected((string) old('service_package_id', $service->service_package_id) === (string) $package->id)>
                        {{ $package->name }} — {{ $package->download_speed }}/{{ $package->upload_speed }} Mbps — Rp {{ number_format((float) $package->monthly_price, 0, ',', '.') }}
                    </option>
                @endforeach
            </x-form.select>
        </div>

        <div class="col-md-6">
            <x-form.input type="number" name="monthly_price" label="Harga Bulanan (Rp)" min="0" step="1000"
                          :value="$service->monthly_price !== null ? (float) $service->monthly_price : ''" required
                          help="Terisi otomatis dari paket; boleh diubah (mis. harga khusus)." />
        </div>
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
            <x-form.select name="status" label="Status" :options="$statusLabels" :placeholder="null"
                           :selected="$service->status ?: 'pending'" required />
        </div>
        <div class="col-12">
            <x-form.textarea name="notes" label="Catatan">{{ $service->notes }}</x-form.textarea>
        </div>
    </div>
</x-card>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Harga otomatis dari paket yang dipilih.
    const packageSelect = document.getElementById('service_package_id');
    const monthlyPrice = document.getElementById('monthly_price');
    const installationFee = document.getElementById('installation_fee');

    if (packageSelect && monthlyPrice && installationFee) {
        packageSelect.addEventListener('change', function () {
            const option = this.options[this.selectedIndex];
            if (option.dataset.price) monthlyPrice.value = Math.round(option.dataset.price);
            installationFee.value = Math.round(option.dataset.installation || 0);
        });
    }

    // Saring daftar pelanggan.
    const filter = document.getElementById('customer-filter');
    const customerSelect = document.getElementById('customer_id');

    if (filter && customerSelect) {
        filter.addEventListener('input', function () {
            const term = this.value.trim().toLowerCase();
            let firstVisible = null;

            Array.from(customerSelect.options).forEach(function (option) {
                const match = term === '' || (option.dataset.search || '').includes(term);
                option.hidden = !match;
                if (match && !firstVisible) firstVisible = option;
            });

            if (term !== '' && firstVisible && customerSelect.selectedOptions[0]?.hidden !== false) {
                firstVisible.selected = true;
            }
        });
    }
});
</script>
@endpush
