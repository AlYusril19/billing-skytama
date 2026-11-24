@extends('layouts.app')

@section('title', 'Edit Customer')

@section('content')

<x-page-header title="Edit Customer" subtitle="{{ $customer->customer_code }} — {{ $customer->name }}">
    <x-slot:actions>
        <x-button.cancel :href="route('customers.show', $customer)">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<form action="{{ route('customers.update', $customer) }}" method="POST" novalidate>
    @csrf
    @method('PUT')
    @include('customers._form')
</form>

@endsection
