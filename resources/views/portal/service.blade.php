@extends('layouts.portal')

@section('title', 'Layanan Saya')

@section('content')

<h1 class="h4 mb-3">Layanan Internet</h1>

@if(! $service)
    <div class="card"><div class="card-body text-muted">Belum ada layanan terdaftar.</div></div>
@else
    <div class="card">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div>
                    <div class="h5 mb-0">{{ $service->package?->name }}</div>
                    <small class="text-muted">{{ $service->service_number }}</small>
                </div>
                <x-status-badge type="service" :status="$service->status" />
            </div>

            @if($service->status === 'suspended')
                <div class="alert alert-warning" role="status">
                    Layanan sedang dihentikan sementara (suspend). Lunasi tagihan atau hubungi kami agar layanan aktif kembali.
                </div>
            @elseif($service->status === 'terminated')
                <div class="alert alert-secondary" role="status">Layanan sudah diputus.</div>
            @endif

            <dl class="row mb-0">
                <dt class="col-6 fw-normal text-muted">Harga paket / bulan</dt>
                <dd class="col-6 text-end">@rupiah($service->monthly_price)</dd>
                <dt class="col-6 fw-normal text-muted">Aturan bayar</dt>
                <dd class="col-6 text-end">{{ $service->billingTermLabel() }}</dd>
                <dt class="col-6 fw-normal text-muted">Tanggal aktivasi</dt>
                <dd class="col-6 text-end">{{ $service->activation_date?->translatedFormat('d F Y') ?? '-' }}</dd>
                <dt class="col-6 fw-normal text-muted">Tanggal tagih</dt>
                <dd class="col-6 text-end">Setiap tanggal {{ $service->billing_day ?? '-' }}</dd>
                <dt class="col-6 fw-normal text-muted">Periode berlangganan</dt>
                <dd class="col-6 text-end">
                    {{ $service->isPostpaid()
                        ? 'Tagihan tgl '.$service->billing_day.' untuk pemakaian bulan sebelumnya'
                        : 'Tagihan tgl '.$service->billing_day.' untuk masa layanan 1 bulan ke depan' }}
                </dd>
            </dl>
        </div>
    </div>
    <p class="small text-muted mt-3">
        Perubahan paket, pemutusan, atau pemindahan layanan dilakukan oleh admin. Silakan hubungi kami untuk mengajukannya.
    </p>
@endif

@endsection
