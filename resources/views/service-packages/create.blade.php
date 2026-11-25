@extends('layouts.app')

@section('title', 'Tambah Paket Layanan')

@section('content')

<x-page-header title="Tambah Paket Layanan" subtitle="Atur kecepatan dan harga paket internet">
    <x-slot:actions>
        <x-button.cancel :href="route('service-packages.index')">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<form action="{{ route('service-packages.store') }}" method="POST" novalidate>
    @csrf
    @include('service-packages._form', ['servicePackage' => null])
</form>

@endsection
