@extends('layouts.portal')

@section('title', $mode === 'activate' ? 'Aktivasi Akun' : 'Reset Password')

@section('content')
<div class="card mx-auto" style="max-width: 440px;">
    <div class="card-body">
        <h1 class="h4 mb-1">{{ $mode === 'activate' ? 'Buat Password Portal' : 'Buat Password Baru' }}</h1>

        @if(! $valid)
            <div class="alert alert-warning mt-3" role="alert">
                Link ini tidak berlaku, sudah dipakai, atau kedaluwarsa.
                {{ $mode === 'activate' ? 'Minta link aktivasi baru ke admin.' : 'Minta link reset baru.' }}
            </div>
            <a href="{{ $mode === 'activate' ? route('portal.login') : route('portal.password.request') }}" class="btn btn-outline-primary w-100">
                {{ $mode === 'activate' ? 'Ke halaman masuk' : 'Minta link baru' }}
            </a>
        @else
            <p class="text-muted mb-4">{{ $customer?->name }} · {{ $customer?->customer_code }}</p>
            <form action="{{ $action }}" method="POST" novalidate>
                @csrf
                <x-form.input type="password" name="password" label="Password baru" required autocomplete="new-password"
                    help="Minimal 8 karakter, berisi huruf dan angka." />
                <x-form.input type="password" name="password_confirmation" label="Ulangi password" required autocomplete="new-password" />
                <button type="submit" class="btn btn-primary w-100">Simpan Password</button>
            </form>
        @endif
    </div>
</div>
@endsection
