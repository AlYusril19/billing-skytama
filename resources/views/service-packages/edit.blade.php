@extends('layouts.app')

@section('title', 'Edit Paket Layanan')

@section('content')

<div class="card">
    <div class="card-body">

        <form action="{{ route('service-packages.update', $servicePackage) }}" method="POST">

            @csrf
            @method('PUT')

            @include('service-packages._form')

            <div class="d-flex justify-content-end gap-2 mt-3">
                <x-button.cancel :href="route('service-packages.index')" />
                <x-button.save />
            </div>

        </form>

    </div>
</div>

@endsection