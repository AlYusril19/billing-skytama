<div class="row">

    <div class="col-md-12">

        <x-form.input
            name="customer_name"
            label="Customer"
            :value="$customer->name"
            readonly
        />

    </div>

</div>

<div class="row">

    <div class="col-md-12">

        <x-form.select
            name="service_package_id"
            label="Paket Layanan"
            required
        >

            <option value="">-- Pilih Paket --</option>

            @foreach($packages as $package)

                <option
                    value="{{ $package->id }}"
                    data-price="{{ $package->monthly_price }}"
                    data-installation="{{ $package->installation_fee }}"
                    @selected(old('service_package_id', $service->service_package_id) == $package->id)
                >
                    {{ $package->name }}
                    -
                    {{ $package->download_speed }}/{{ $package->upload_speed }} Mbps
                    -
                    Rp {{ number_format($package->monthly_price,0,',','.') }}
                </option>

            @endforeach

        </x-form.select>

    </div>

</div>

<div class="row">
{{-- {{ dd($service) }} --}}
    <div class="col-md-4">

        <x-form.input
            name="activation_date"
            label="Tanggal Aktivasi"
            type="date"
            :value="optional($service->activation_date)?->format('Y-m-d')"
        />

    </div>

    <div class="col-md-4">

        <x-form.input
            name="billing_start_date"
            label="Tanggal Mulai Billing"
            type="date"
            :value="optional($service->billing_start_date)?->format('Y-m-d')"
        />

    </div>

    <div class="col-md-4">

        <x-form.input
            type="number"
            name="billing_day"
            label="Tanggal Billing"
            min="1"
            max="31"
            :value="old('billing_day', $service->billing_day ?: now()->day)"
            required
        />

    </div>

</div>

<div class="row">

    <div class="col-md-6">

        <x-form.input
            type="number"
            name="monthly_price"
            label="Harga Bulanan"
            :value="old('monthly_price', $service->monthly_price)"
            required
        />

    </div>

    <div class="col-md-6">

        <x-form.input
            type="number"
            name="installation_fee"
            label="Biaya Instalasi"
            :value="old('installation_fee', $service->installation_fee)"
        />

    </div>

</div>

<div class="row">

    <div class="col-md-6">

        <x-form.select
            name="status"
            label="Status"
            :options="[
                'pending' => 'Pending',
                'active' => 'Active',
                'suspended' => 'Suspended',
                'terminated' => 'Terminated',
            ]"
            :selected="old('status', $service->status ?: 'pending')"
            required
        />

    </div>

</div>

<div class="row">

    <div class="col-md-12">

        <x-form.textarea
            name="notes"
            label="Catatan"
        >{{ old('notes', $service->notes) }}</x-form.textarea>

    </div>

</div>