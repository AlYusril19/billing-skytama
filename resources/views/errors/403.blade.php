@extends('layouts.app')

@section('title', 'Akses Ditolak')

@section('content')

<div class="card">
    <div class="card-body text-center py-5">
        <i class="bx bx-block display-4 text-danger" aria-hidden="true"></i>
        <h1 class="h4 mt-3">Akses ditolak</h1>
        <p class="text-muted mb-4">{{ $exception->getMessage() ?: 'Anda tidak memiliki hak akses untuk halaman atau tindakan ini.' }}</p>
        <a href="{{ route('dashboard') }}" class="btn btn-primary">Kembali ke Dashboard</a>
    </div>
</div>

@endsection
