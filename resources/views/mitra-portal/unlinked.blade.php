@extends('layouts.app')

@section('title', 'Akun Mitra')

@section('content')

<div class="card">
    <div class="card-body text-center py-5">
        <i class="bx bx-store-alt display-4 text-info" aria-hidden="true"></i>
        <h1 class="h4 mt-3">Akun mitra belum ditautkan</h1>
        <p class="text-muted mb-4">
            Login berhasil sebagai <strong>{{ $user->name }}</strong> ({{ $user->email }}), akun mitra di web gudang.<br>
            Admin SKYTAMA belum menautkan akun ini ke data mitra di Billing. Hubungi admin agar akun Anda didaftarkan di menu <em>Mitra Reseller</em>.
        </p>
        <div class="d-flex justify-content-center gap-2">
            <a href="{{ route('profile.edit') }}" class="btn btn-outline-secondary">Profil Saya</a>
            <form action="{{ route('logout') }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-primary">Logout</button>
            </form>
        </div>
    </div>
</div>

@endsection
