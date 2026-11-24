@extends('layouts.app')

@section('title', 'Belum Ada Akses')

@section('content')

<div class="card">
    <div class="card-body text-center py-5">
        <i class="bx bx-lock-alt display-4 text-warning" aria-hidden="true"></i>
        <h1 class="h4 mt-3">Akun Anda belum diberi akses Billing</h1>
        <p class="text-muted mb-4">
            Login berhasil sebagai <strong>{{ $user->name }}</strong> ({{ $user->email }}),
            tetapi belum ada role Billing untuk akun ini.<br>
            Hubungi administrator agar diberi role melalui menu <em>Akses User</em>.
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
