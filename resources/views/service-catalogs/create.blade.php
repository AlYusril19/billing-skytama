@extends('layouts.app')

@section('title', 'Tambah Katalog Layanan')

@section('content')

<x-page-header title="Tambah Katalog Layanan" subtitle="Buat kelompok layanan baru sebagai induk paket">
    <x-slot:actions>
        <x-button.cancel :href="route('service-catalogs.index')">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<form action="{{ route('service-catalogs.store') }}" method="POST" novalidate>
    @csrf
    @include('service-catalogs._form', ['serviceCatalog' => null])
</form>

@endsection
