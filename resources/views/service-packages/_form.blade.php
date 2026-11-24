<div class="row">

    <div class="col-md-6">

        <x-form.select
            name="service_catalog_id"
            label="Katalog Layanan"
            required
        >
            @foreach ($catalogs as $catalog)

                <option
                    value="{{ $catalog->id }}"
                    @selected(old('service_catalog_id', $servicePackage->service_catalog_id ?? '') == $catalog->id)
                >
                    {{ $catalog->name }}
                </option>

            @endforeach
        </x-form.select>

    </div>

    <div class="col-md-6">

        <x-form.input
            name="name"
            label="Nama Paket"
            :value="old('name', $servicePackage->name ?? '')"
            required
        />

    </div>

</div>

<div class="row">

    <div class="col-md-6">

        <x-form.input
            name="download_speed"
            label="Download Speed (Mbps)"
            type="number"
            :value="old('download_speed', $servicePackage->download_speed ?? '')"
            required
        />

    </div>

    <div class="col-md-6">

        <x-form.input
            name="upload_speed"
            label="Upload Speed (Mbps)"
            type="number"
            :value="old('upload_speed', $servicePackage->upload_speed ?? '')"
            required
        />

    </div>

</div>

<div class="row">

    <div class="col-md-6">

        <x-form.input
            name="monthly_price"
            label="Harga Bulanan"
            type="number"
            :value="old('monthly_price', $servicePackage->monthly_price ?? '')"
            required
        />

    </div>

    <div class="col-md-6">

        <x-form.input
            name="installation_fee"
            label="Biaya Instalasi"
            type="number"
            :value="old('installation_fee', $servicePackage->installation_fee ?? '')"
        />

    </div>

</div>

<div class="row">

    <div class="col-md-12">

        <x-form.textarea
            name="description"
            label="Deskripsi"
        >{{ old('description', $servicePackage->description ?? '') }}</x-form.textarea>

    </div>

</div>

<div class="row">

    <div class="col-md-6">

        <x-form.select
            name="is_active"
            label="Status"
            required
            :options="[
                1 => 'Aktif',
                0 => 'Non Aktif'
            ]"
            :selected="old('is_active', $servicePackage->is_active ?? 1)"
        />

    </div>

</div>