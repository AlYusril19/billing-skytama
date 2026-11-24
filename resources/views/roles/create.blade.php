@extends('layouts.app')

@section('title', 'Tambah Role')

@section('content')

<x-page-header title="Tambah Role" subtitle="Buat role sesuai tanggung jawab karyawan, lalu tetapkan ke user di menu Akses User." />

<div class="card">
    <div class="card-body">
        <form action="{{ route('roles.store') }}" method="POST" novalidate>
            @csrf

            @include('roles._form')

            <div class="d-flex justify-content-end gap-2 mt-4">
                <x-button.cancel :href="route('roles.index')" />
                <x-button.save />
            </div>
        </form>
    </div>
</div>

@endsection
