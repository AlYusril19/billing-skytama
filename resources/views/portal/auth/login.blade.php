@extends('layouts.portal')

@section('title', 'Masuk Portal')

@section('content')
<div class="card mx-auto" style="max-width: 440px;">
    <div class="card-body">
        <h1 class="h4 mb-1">Portal Pelanggan</h1>
        <p class="text-muted mb-4">Cek tagihan, bayar online, dan lihat riwayat pembayaran.</p>

        <form action="{{ route('portal.login.store') }}" method="POST" novalidate data-login-segar>
            @csrf
            <x-form.input name="identifier" label="No. Pelanggan atau No. HP" required autocomplete="username" autofocus
                placeholder="CUS000001 atau 0812xxxx" />
            <x-form.input type="password" name="password" label="Password" required autocomplete="current-password" />
            <button type="submit" class="btn btn-primary w-100">Masuk</button>
        </form>

        <div class="d-flex justify-content-between flex-wrap gap-2 mt-3 small">
            <a href="{{ route('portal.password.request') }}">Lupa password?</a>
            <a href="{{ route('portal.request') }}">Belum punya akun? Ajukan aktivasi</a>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/login-segar.js') }}?v={{ @filemtime(public_path('assets/js/login-segar.js')) }}"></script>
@endpush
