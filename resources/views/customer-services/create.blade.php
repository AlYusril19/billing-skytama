@extends('layouts.app')

@section('title', 'Tambah Layanan')

@php($backUrl = $customer ? session('customers.list_url', route('customers.index')) : route('services.index'))

@section('content')

<x-page-header title="Tambah Layanan"
               subtitle="{{ $customer ? 'Untuk '.$customer->name.' ('.$customer->customer_code.')' : 'Pilih pelanggan lalu isi paket layanannya' }}">
    <x-slot:actions>
        <x-button.cancel :href="$backUrl">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<form action="{{ $customer ? route('customers.services.store', $customer) : route('services.store') }}" method="POST" novalidate>
    @csrf

    @include('customer-services._form')

    <div class="d-flex justify-content-end gap-2 mb-4">
        <x-button.cancel :href="$backUrl" />
        <x-button.save>Simpan Layanan</x-button.save>
    </div>
</form>

@endsection
