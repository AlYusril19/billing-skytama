@extends('layouts.app')

@section('title', 'Edit Layanan')

@section('content')

<x-page-header title="Edit Layanan {{ $service->service_number }}" subtitle="{{ $customer->name }} ({{ $customer->customer_code }})">
    <x-slot:actions>
        <x-button.cancel :href="route('customers.show', $customer)">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<form action="{{ route('customers.services.update', [$customer, $service]) }}" method="POST" novalidate>
    @csrf
    @method('PUT')

    @include('customer-services._form')

    <div class="d-flex justify-content-end gap-2 mb-4">
        <x-button.cancel :href="route('customers.show', $customer)" />
        <x-button.save />
    </div>
</form>

@endsection
