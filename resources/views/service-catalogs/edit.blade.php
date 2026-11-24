@extends('layouts.app')

@section('title', 'Edit Katalog Layanan')

@section('content')

<x-page-header
    title="Edit Katalog Layanan"
    subtitle="Ubah informasi katalog layanan">

    <x-slot:actions>

        <x-button.cancel
            :href="route('service-catalogs.index')" />

    </x-slot:actions>

</x-page-header>

<form
    action="{{ route('service-catalogs.update', $serviceCatalog) }}"
    method="POST">

    @csrf
    @method('PUT')

    <x-card title="Informasi Katalog">

        <div class="row">

            <div class="col-md-6">

                <x-form.input
                    name="name"
                    label="Nama Katalog"
                    :value="old('name', $serviceCatalog->name)"
                    required />

            </div>

            <div class="col-md-6">

                <x-form.select
                    name="is_active"
                    label="Status"
                    :selected="old('is_active', $serviceCatalog->is_active)"
                    :options="[
                        1 => 'Aktif',
                        0 => 'Tidak Aktif',
                    ]" />

            </div>

            <div class="col-12">

                <x-form.textarea
                    name="description"
                    label="Deskripsi">

                    {{ old('description', $serviceCatalog->description) }}

                </x-form.textarea>

            </div>

        </div>

        <x-slot:footer>

            <x-button.cancel
                :href="route('service-catalogs.index')" />

            <x-button.save>
                Update
            </x-button.save>

        </x-slot:footer>

    </x-card>

</form>

@endsection