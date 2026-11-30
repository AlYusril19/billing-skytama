@extends('layouts.portal')

@section('title', 'Aktivasi Akun')

@section('content')
<div class="card mx-auto" style="max-width: 440px;">
    <div class="card-body">
        <h1 class="h4 mb-1">Ajukan Aktivasi Akun</h1>
        <p class="text-muted mb-4">
            Isi sesuai data berlangganan Anda. Setelah diverifikasi admin, link untuk membuat password
            dikirim ke WhatsApp yang terdaftar.
        </p>

        <form action="{{ route('portal.request.store') }}" method="POST" novalidate>
            @csrf
            <x-form.input name="customer_code" label="No. Pelanggan" required placeholder="CUS000001" help="Tertera di invoice / pesan tagihan." />
            <x-form.input name="nik" label="NIK (16 digit)" required inputmode="numeric" maxlength="16" />
            <x-form.input name="phone" label="No. HP / WhatsApp terdaftar" required inputmode="tel" autocomplete="tel" />
            <button type="submit" class="btn btn-primary w-100">Kirim Permintaan</button>
        </form>

        <p class="small mt-3 mb-0"><a href="{{ route('portal.login') }}">Kembali ke halaman masuk</a></p>
    </div>
</div>
@endsection
