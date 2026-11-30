@extends('layouts.app')

@section('title', 'Tambah Router')

@section('content')

<x-page-header title="Tambah Router MikroTik" subtitle="Billing hanya membaca & mengubah PPPoE secret / sesi aktif. Konfigurasi router lain tidak disentuh.">
    <x-slot:actions>
        <x-button.cancel :href="route('network.routers.index')">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<form action="{{ route('network.routers.store') }}" method="POST" novalidate autocomplete="off">
    @csrf
    @include('network.routers._form')
</form>

@endsection
