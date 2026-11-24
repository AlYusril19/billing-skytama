@extends('layouts.app')

@section('title', 'Tambah Katalog Layanan')

@section('content')

<x-page-header
    title="Tambah Katalog Layanan"
    subtitle="Tambahkan katalog layanan baru">

    <x-slot:actions>

        <x-button.cancel
            :href="route('service-catalogs.index')" />

    </x-slot:actions>

</x-page-header>

<form
    action="{{ route('service-catalogs.store') }}"
    method="POST">

    @csrf

    <x-card title="Informasi Katalog">

        <div class="row">

            <div class="col-md-6">

                <x-form.input
                    name="name"
                    label="Nama Katalog"
                    required />

            </div>

            <div class="col-md-6">

                <x-form.select
                    name="is_active"
                    label="Status"
                    :options="[
                        1 => 'Aktif',
                        0 => 'Tidak Aktif',
                    ]" />

            </div>

            <div class="col-12">

                <x-form.textarea
                    name="description"
                    label="Deskripsi" />

            </div>

        </div>

        <x-slot:footer>

            <x-button.cancel
                :href="route('service-catalogs.index')" />

            <x-button.save>
                Simpan
            </x-button.save>

        </x-slot:footer>

    </x-card>

</form>

@endsection