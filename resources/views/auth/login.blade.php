@extends('layouts.auth')

@section('title', 'Masuk')

@section('content')

<h1 class="h4 mb-2">Selamat datang 👋</h1>
<p class="mb-4">Masuk dengan akun Gudang Anda untuk mengelola billing.</p>

@if(session('status'))
    <div class="alert alert-success" role="status">{{ session('status') }}</div>
@endif

<form id="formAuthentication" class="mb-3" method="POST" action="{{ route('login') }}" novalidate data-login-segar>
    @csrf

    <div class="mb-3">
        <label for="email" class="form-label">Email</label>
        <input type="email" id="email" name="email" value="{{ old('email') }}"
               class="form-control @error('email') is-invalid @enderror"
               placeholder="nama@skytama.com" required autofocus autocomplete="username"
               @error('email') aria-invalid="true" aria-describedby="email-error" @enderror />
        @error('email')
            <div id="email-error" class="invalid-feedback" role="alert">{{ $message }}</div>
        @enderror
    </div>

    <div class="mb-3 form-password-toggle">
        <label class="form-label" for="password">Password</label>
        <div class="input-group input-group-merge @error('password') has-validation @enderror">
            <input type="password" id="password" name="password"
                   class="form-control @error('password') is-invalid @enderror"
                   placeholder="&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;"
                   required autocomplete="current-password"
                   @error('password') aria-invalid="true" aria-describedby="password-error" @enderror />
            <button type="button" class="input-group-text cursor-pointer" id="toggle-password"
                    aria-label="Tampilkan password" aria-controls="password" aria-pressed="false">
                <i class="bx bx-hide" aria-hidden="true"></i>
            </button>
            @error('password')
                <div id="password-error" class="invalid-feedback" role="alert">{{ $message }}</div>
            @enderror
        </div>
    </div>

    <div class="mb-3">
        <div class="form-check">
            <input class="form-check-input" type="checkbox" id="remember_me" name="remember" @checked(old('remember'))>
            <label class="form-check-label" for="remember_me">Ingat saya</label>
        </div>
    </div>

    <button class="btn btn-primary d-grid w-100" type="submit">Masuk</button>
</form>

<p class="text-center text-muted small mb-0">
    Lupa password atau belum punya akun? Hubungi admin Gudang.
</p>

@endsection

@push('scripts')
<script src="{{ asset('assets/js/login-segar.js') }}?v={{ @filemtime(public_path('assets/js/login-segar.js')) }}"></script>
<script>
    (function () {
        const input = document.getElementById('password');
        const button = document.getElementById('toggle-password');
        button.addEventListener('click', function () {
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(show));
            button.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
            button.querySelector('i').className = 'bx ' + (show ? 'bx-show' : 'bx-hide');
        });
    })();
</script>
@endpush
