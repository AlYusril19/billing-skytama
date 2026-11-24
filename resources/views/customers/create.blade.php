@extends('layouts.app')

@section('title', 'Tambah Customer')

@section('content')

<x-page-header
    title="Tambah Customer"
    subtitle="Tambah data customer baru">

    <x-slot:actions>

        <x-button.cancel
            :href="route('customers.index')" />

    </x-slot:actions>

</x-page-header>

<form
    action="{{ route('customers.store') }}"
    method="POST">

    @csrf

    <x-card>

        <div class="row">

            <div class="col-md-6">

                <x-form.input
                    name="name"
                    label="Nama Customer"
                    required />

            </div>

            <div class="col-md-6">

                <x-form.input
                    name="company"
                    label="Nama Perusahaan" />

            </div>

            <div class="col-md-6">

                <x-form.input
                    name="phone"
                    label="Nomor HP"
                    required />

            </div>

            <div class="col-md-6">

                <x-form.input
                    name="email"
                    label="Email" />

            </div>

            <div class="col-md-6">

                <x-form.input
                    name="nik"
                    label="NIK" />

            </div>

            <div class="col-md-6">

                <x-form.input
                    name="npwp"
                    label="NPWP" />

            </div>

            <div class="col-md-6">

                <x-form.input
                    name="village"
                    label="Desa" />

            </div>

            <div class="col-md-6">

                <x-form.select
                    name="status"
                    label="Status"
                    :options="[
                        'pending' => 'Pending',
                        'active' => 'Aktif',
                        'terminated' => 'Berhenti'
                    ]"/>

            </div>

            <div class="col-12">

                <x-form.textarea
                    name="address"
                    label="Alamat"/>

            </div>

            <div class="col-12">

                <x-form.textarea
                    name="notes"
                    label="Catatan"/>

            </div>

        </div>

        <x-slot:footer>

            <x-button.cancel
                :href="route('customers.index')"/>

            <x-button.save/>

        </x-slot:footer>

    </x-card>

</form>

@endsection