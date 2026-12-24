{{-- Tombol ajukan pembatalan salah catat. $jenis (PaymentCancellationController::SLUGS), $id --}}
@if(\App\Services\Payment\PaymentCancellationService::canRequest(auth()->user()))
    <a href="{{ route('cancellations.create', [$jenis, $id]) }}" class="btn btn-sm btn-outline-danger text-nowrap d-print-none">
        <i class="bx bx-x-circle me-1" aria-hidden="true"></i>Batalkan
    </a>
@endif
