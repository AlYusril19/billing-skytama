@extends('layouts.app')

@section('title', 'Tambah Paket Layanan')

@section('content')

<div class="card">
    <div class="card-body">

        <form action="{{ route('service-packages.store') }}" method="POST">

            @csrf

            @include('service-packages._form')

            <div class="d-flex justify-content-end gap-2 mt-3">
                <x-button.cancel :href="route('service-packages.index')" />
                <x-button.save />
            </div>

        </form>

    </div>
</div>

@endsection