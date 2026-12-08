@extends('layouts.app')

@section('title', 'Daftarkan Mitra')

@section('content')

<x-page-header title="Daftarkan Mitra Reseller"
               subtitle="Mitra memakai layanan Mitra Reseller. Tagihannya dibuat tiap bulan dari harga pokok penjualan mitra + biaya admin + BHP USO.">
    <x-slot:actions>
        <x-button.cancel :href="route('mitras.index')">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<form action="{{ route('mitras.store') }}" method="POST" novalidate>
    @csrf

    @include('mitras._form')

    <div class="d-flex justify-content-end gap-2 mb-4">
        <x-button.cancel :href="route('mitras.index')" />
        <x-button.save>Daftarkan Mitra</x-button.save>
    </div>
</form>

@endsection
