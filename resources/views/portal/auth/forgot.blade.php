@extends('layouts.portal')

@section('title', 'Lupa Password')

@section('content')
<div class="card mx-auto" style="max-width: 440px;">
    <div class="card-body">
        <h1 class="h4 mb-1">Lupa Password</h1>
        <p class="text-muted mb-4">Link untuk membuat password baru dikirim ke WhatsApp yang terdaftar.</p>

        <form action="{{ route('portal.password.email') }}" method="POST" novalidate>
            @csrf
            <x-form.input name="identifier" label="No. Pelanggan atau No. HP" required autocomplete="username" />
            <button type="submit" class="btn btn-primary w-100">Kirim Link Reset</button>
        </form>

        <p class="small mt-3 mb-0"><a href="{{ route('portal.login') }}">Kembali ke halaman masuk</a></p>
    </div>
</div>
@endsection
