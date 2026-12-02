@extends('layouts.app')

@section('title', 'Cetak Ulang Perlu Persetujuan')

@section('content')

<x-page-header title="Cetak ulang perlu persetujuan admin" :subtitle="'Kwitansi '.$number.' · transaksi '.$issuedAt->format('d/m/Y H:i')">
    <x-slot:actions>
        <a href="{{ $backUrl }}" class="btn btn-outline-secondary"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Kembali</a>
    </x-slot:actions>
</x-page-header>

<div class="row">
    <div class="col-lg-7">
        <div class="card mb-4">
            <div class="card-body">
                <div class="alert alert-warning" role="status">
                    <i class="bx bx-lock-alt me-1" aria-hidden="true"></i>
                    @if($reason === 'expired')
                        Kwitansi ini dibuat <strong>sebelum hari ini</strong>. Cetak ulang mandiri hanya bisa di hari transaksi.
                    @else
                        Batas cetak ulang mandiri (<strong>{{ $limit }}x</strong>) untuk kwitansi ini sudah habis.
                    @endif
                    Minta persetujuan admin. Satu persetujuan berlaku untuk satu kali cetak.
                </div>

                @if($request && $request->status === \App\Models\ReceiptReprintRequest::STATUS_PENDING)
                    <div class="d-flex align-items-center gap-2" role="status">
                        <span class="badge bg-label-warning">Menunggu admin</span>
                        <span class="small text-muted">Diajukan {{ $request->created_at->format('d/m/Y H:i') }}: "{{ $request->reason }}"</span>
                    </div>
                    <p class="small text-muted mt-2 mb-0">Halaman ini bisa dibuka lagi nanti. Setelah disetujui, klik <a href="{{ $retryUrl }}">Cetak ulang sekarang</a>.</p>
                @else
                    @if($request && $request->status === \App\Models\ReceiptReprintRequest::STATUS_REJECTED)
                        <p class="small text-danger">Permintaan terakhir ditolak{{ $request->decision_note ? ': '.$request->decision_note : '' }}.</p>
                    @endif
                    <form action="{{ route('receipts.reprint-requests.store') }}" method="POST">
                        @csrf
                        <input type="hidden" name="type" value="{{ $type }}">
                        <input type="hidden" name="id" value="{{ $id }}">
                        <x-form.textarea name="reason" label="Alasan cetak ulang" rows="2" required
                                         placeholder="Mis. HP restart saat mencetak, kertas macet, pelanggan minta salinan" />
                        <button type="submit" class="btn btn-primary"><i class="bx bx-send me-1" aria-hidden="true"></i>Minta persetujuan admin</button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
