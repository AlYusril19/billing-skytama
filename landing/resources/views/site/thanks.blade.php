@extends('landing::site.layout')

@php($viaGateway = $result['channel'] === \Landing\Services\RegistrationService::CHANNEL_GATEWAY)

@section('content')
<section class="section">
    <div class="container thanks">
        <div class="thanks-icon" aria-hidden="true">✓</div>
        @if($viaGateway)
            <h1 class="section-title">Pendaftaran terkirim</h1>
            <p class="section-lead">Terima kasih. Data pendaftaran untuk paket <strong>{{ $result['package'] }}</strong> sudah kami terima. Konfirmasi telah dikirim ke WhatsApp Anda dan tim kami akan segera menghubungi Anda.</p>
            @if($result['whatsapp_url'])
                <p>Ingin bertanya langsung? <a href="{{ $result['whatsapp_url'] }}" target="_blank" rel="noopener">Chat Admin via WhatsApp</a>.</p>
            @endif
            <a href="{{ route('landing.site.home') }}" class="btn btn-primary btn-lg">Kembali ke Beranda</a>
        @else
            <h1 class="section-title">Satu langkah lagi</h1>
            <p class="section-lead">Kirim data pendaftaran Anda ke Admin melalui WhatsApp. Pesan sudah kami siapkan — Anda cukup menekan tombol kirim di WhatsApp.</p>
            @if($result['whatsapp_url'])
                <a href="{{ $result['whatsapp_url'] }}" class="btn btn-wa btn-lg" data-auto-open rel="noopener">Kirim via WhatsApp</a>
                <p class="form-note">WhatsApp akan terbuka otomatis. Bila tidak terbuka, tekan tombol di atas.</p>
            @else
                <p>Silakan hubungi kantor kami di {{ $company['phone'] ?? '-' }}.</p>
            @endif
        @endif
    </div>
</section>
@endsection
