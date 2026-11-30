@extends('layouts.app')

@section('title', 'Ubah Router')

@section('content')

<x-page-header :title="'Ubah Router '.$router->name">
    <x-slot:actions>
        <x-button.cancel :href="route('network.routers.show', $router)">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<form action="{{ route('network.routers.update', $router) }}" method="POST" novalidate autocomplete="off">
    @csrf
    @method('PUT')
    @include('network.routers._form')
</form>

<div class="card border-danger mt-4">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h2 class="h6 mb-1">Hapus router</h2>
            <p class="text-muted small mb-0">Hanya bisa bila tidak ada layanan yang dipetakan ke router ini. Untuk sementara, cukup nonaktifkan.</p>
        </div>
        <form action="{{ route('network.routers.destroy', $router) }}" method="POST" onsubmit="return confirm('Hapus router ini?');">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-outline-danger">Hapus Router</button>
        </form>
    </div>
</div>

@endsection
