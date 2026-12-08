@extends('layouts.app')

@section('title', 'Ubah Mitra')

@section('content')

<x-page-header :title="'Ubah Mitra '.$service->customer->name"
               subtitle="Tarif & cashback baru dipakai untuk invoice berikutnya; invoice yang sudah dibuat tidak berubah.">
    <x-slot:actions>
        <x-button.cancel :href="route('mitras.show', $service)">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<form action="{{ route('mitras.update', $service) }}" method="POST" novalidate>
    @csrf
    @method('PUT')

    @include('mitras._form')

    <div class="d-flex justify-content-end gap-2 mb-4">
        <x-button.cancel :href="route('mitras.show', $service)" />
        <x-button.save>Simpan</x-button.save>
    </div>
</form>

@endsection
