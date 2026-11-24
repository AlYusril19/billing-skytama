@extends('layouts.app')

@section('title', 'Ubah Role')

@section('content')

<x-page-header title="Ubah Role: {{ $role->name }}" subtitle="Perubahan langsung berlaku untuk semua user pemegang role ini dan tercatat di riwayat aktivitas." />

<div class="card">
    <div class="card-body">
        <form action="{{ route('roles.update', $role) }}" method="POST" novalidate>
            @csrf
            @method('PUT')

            @include('roles._form')

            <div class="d-flex justify-content-end gap-2 mt-4">
                <x-button.cancel :href="route('roles.index')" />
                <x-button.save />
            </div>
        </form>
    </div>
</div>

@endsection
