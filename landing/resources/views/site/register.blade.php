@extends('landing::site.layout')

@section('content')
@include('landing::site.partials.page-hero', ['title' => 'Daftar Pasang Baru', 'lead' => 'Isi data di bawah ini. Tim kami akan menghubungi Anda melalui WhatsApp untuk pengecekan jaringan dan jadwal pemasangan.'])

<section class="section">
    <div class="container contact">
        <div>
            <h2 class="section-title" style="font-size:1.5rem">Cara mendaftar</h2>
            <ol class="prose" style="padding-left:1.2em">
                <li>Pilih paket dan isi formulir.</li>
                <li>Admin mengecek ketersediaan jaringan di lokasi Anda.</li>
                <li>Teknisi datang untuk pemasangan sesuai jadwal.</li>
            </ol>
            @include('landing::site.partials.contact-list')
        </div>
        @include('landing::site.partials.register-form', ['packages' => $packages, 'selected' => $selected])
    </div>
</section>
@endsection
