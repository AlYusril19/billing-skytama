@extends('layouts.app')

@section('title', 'Edit Katalog Layanan')

@section('content')

<x-page-header title="Edit Katalog: {{ $serviceCatalog->name }}" subtitle="{{ $serviceCatalog->code }}">
    <x-slot:actions>
        <x-button.cancel :href="route('service-catalogs.index')">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<form action="{{ route('service-catalogs.update', $serviceCatalog) }}" method="POST" novalidate>
    @csrf
    @method('PUT')
    @include('service-catalogs._form')
</form>

@endsection
