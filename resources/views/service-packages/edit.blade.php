@extends('layouts.app')

@section('title', 'Edit Paket Layanan')

@section('content')

<x-page-header title="Edit Paket: {{ $servicePackage->name }}" subtitle="{{ $servicePackage->package_code }}">
    <x-slot:actions>
        <x-button.cancel :href="route('service-packages.index')">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<form action="{{ route('service-packages.update', $servicePackage) }}" method="POST" novalidate>
    @csrf
    @method('PUT')
    @include('service-packages._form')
</form>

@endsection
