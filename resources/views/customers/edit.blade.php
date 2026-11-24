@extends('layouts.app')

@section('title', 'Edit Customer')

@section('content')

<x-page-header
    title="Edit Customer"
    subtitle="Perbarui data customer">

    <x-slot:actions>

        <x-button.cancel
            :href="route('customers.index')" />

    </x-slot:actions>

</x-page-header>

<form
    action="{{ route('customers.update', $customer) }}"
    method="POST">

    @csrf
    @method('PUT')

    <x-card>

        <div class="row">

            <div class="col-md-6">

                <x-form.input
                    name="name"
                    label="Nama Customer"
                    :value="$customer->name"
                    required />

            </div>

            <div class="col-md-6">

                <x-form.input
                    name="company"
                    label="Nama Perusahaan"
                    :value="$customer->company" />

            </div>

            <div class="col-md-6">

                <x-form.input
                    name="phone"
                    label="Nomor HP"
                    :value="$customer->phone"
                    required />

            </div>

            <div class="col-md-6">

                <x-form.input
                    name="email"
                    label="Email"
                    :value="$customer->email" />

            </div>

            <div class="col-md-6">

                <x-form.input
                    name="nik"
                    label="NIK"
                    :value="$customer->nik" />

            </div>

            <div class="col-md-6">

                <x-form.input
                    name="npwp"
                    label="NPWP"
                    :value="$customer->npwp" />

            </div>

            <div class="col-md-6">

                <x-form.input
                    name="village"
                    label="Desa"
                    :value="$customer->village" />

            </div>

            <div class="col-md-6">

                <x-form.select
                    name="status"
                    label="Status"
                    :selected="$customer->status"
                    :options="[
                        'pending' => 'Pending',
                        'active' => 'Aktif',
                        'terminated' => 'Berhenti'
                    ]"/>

            </div>

            <div class="col-12">

                <x-form.textarea
                    name="address"
                    label="Alamat">{{ $customer->address }}</x-form.textarea>

            </div>

            <div class="col-12">

                <x-form.textarea
                    name="notes"
                    label="Catatan">{{ $customer->notes }}</x-form.textarea>

            </div>

        </div>

        <x-slot:footer>

            <x-button.cancel
                :href="route('customers.index')" />

            <x-button.save>
                Update Customer
            </x-button.save>

        </x-slot:footer>

    </x-card>

</form>

@endsection