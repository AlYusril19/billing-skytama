@extends('layouts.app')

@section('title', 'Tambah Customer')

@section('content')

<x-page-header title="Tambah Customer" subtitle="Daftarkan customer baru">
    <x-slot:actions>
        <x-button.cancel :href="route('customers.index')">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<form action="{{ route('customers.store') }}" method="POST" novalidate>
    @csrf
    @include('customers._form', ['customer' => null])
</form>

@endsection
