@extends('layouts.app')

@section('title', 'Review Suspend')

@section('content')

<x-page-header title="Review Suspend"
               subtitle="Layanan aktif dengan tagihan lewat jatuh tempo ≥ {{ $suspendAfterDays }} hari dan tanpa toleransi aktif">
    <x-slot:actions>
        @can('configurations.manage')
        <a href="{{ route('configurations.index') }}" class="btn btn-outline-secondary">
            <i class="bx bx-cog me-1" aria-hidden="true"></i>Atur Batas Hari
        </a>
        @endcan
    </x-slot:actions>
</x-page-header>

@if($errors->any())
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0 ps-3">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="alert alert-info" role="note">
    Layanan yang sudah dipetakan PPPoE diisolir lewat router; status menjadi <em>Suspend</em> setelah isolir terverifikasi
    (pantau di <a href="{{ route('network.actions.index') }}">Tindakan Jaringan</a>). Layanan belum dipetakan hanya berubah status di Billing.
</div>

@if($candidates->isEmpty())
    <x-card>
        <x-empty text="Tidak ada layanan yang perlu disuspend." />
        <p class="text-muted text-center mb-0">Semua layanan masih dalam batas pembayaran atau sedang diberi toleransi.</p>
    </x-card>
@else
    <form action="{{ route('billings.suspension-review.process') }}" method="POST" id="suspensionForm">
        @csrf
        <input type="hidden" name="action" id="action" value="">

        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h2 class="h5 mb-1">Kandidat Suspend</h2>
                    <small class="text-muted"><span id="selectedCount">0</span> dari {{ $candidates->count() }} layanan dipilih</small>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-warning" onclick="showToleranceModal()">
                        <i class="bx bx-time me-1" aria-hidden="true"></i>Beri Toleransi
                    </button>
                    <button type="button" class="btn btn-danger" onclick="submitSuspension()">
                        <i class="bx bx-block me-1" aria-hidden="true"></i>Suspend yang Dipilih
                    </button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <caption class="visually-hidden">Kandidat suspend</caption>
                    <thead>
                        <tr>
                            <th scope="col" style="width: 40px">
                                <input type="checkbox" class="form-check-input" id="selectAll" aria-label="Pilih semua layanan">
                            </th>
                            <th scope="col">Pelanggan</th>
                            <th scope="col">Layanan</th>
                            <th scope="col">Invoice Tertua</th>
                            <th scope="col">Lewat</th>
                            <th scope="col" class="text-end">Sisa</th>
                            <th scope="col">Jaringan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($candidates as $service)
                            <tr>
                                <td>
                                    <input type="checkbox" class="form-check-input service-checkbox" name="service_ids[]"
                                           value="{{ $service->id }}" id="svc-{{ $service->id }}"
                                           @checked(in_array($service->id, old('service_ids', [])))>
                                    <label for="svc-{{ $service->id }}" class="visually-hidden">Pilih {{ $service->customer->name }} {{ $service->service_number }}</label>
                                </td>
                                <td>
                                    <a href="{{ route('customers.outstanding', $service->customer) }}" class="fw-semibold"><x-customer-name :customer="$service->customer" /></a>
                                    <small class="d-block"><a href="tel:{{ $service->customer->phone }}" class="text-muted">{{ $service->customer->phone }}</a></small>
                                </td>
                                <td>{{ $service->service_number }}</td>
                                <td>
                                    <a href="{{ route('billings.show', $service->suspension_billing) }}">{{ $service->suspension_billing->invoice_number }}</a>
                                    <small class="text-muted d-block">jatuh tempo {{ $service->suspension_billing->due_date->format('d/m/Y') }}</small>
                                </td>
                                <td><span class="badge bg-label-danger">{{ $service->suspension_days_overdue }} hari</span></td>
                                <td class="text-end text-nowrap fw-semibold">@rupiah($service->suspension_outstanding)</td>
                                <td>
                                    @if($service->isNetworkMapped())
                                        <x-status-badge type="network" :status="$service->connection->networkState()" />
                                        <small class="text-muted d-block">{{ $service->connection->pppoe_username }}</small>
                                    @else
                                        <span class="badge bg-label-secondary">Belum dipetakan</span>
                                        <small class="text-muted d-block">status Billing saja</small>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </form>

    <div class="modal fade" id="toleranceModal" tabindex="-1" aria-labelledby="toleranceModalTitle" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title h5" id="toleranceModalTitle">Beri Toleransi</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted">Layanan terpilih tidak muncul sebagai kandidat suspend sampai tanggal ini.</p>
                    <div class="mb-3">
                        <label for="tolerance_until" class="form-label">Toleransi sampai <span class="text-danger" aria-hidden="true">*</span></label>
                        <input id="tolerance_until" type="date" name="tolerance_until" form="suspensionForm" class="form-control"
                               min="{{ now()->toDateString() }}" value="{{ old('tolerance_until', now()->addDays(7)->toDateString()) }}" required>
                    </div>
                    <div class="mb-0">
                        <label for="tolerance_note" class="form-label">Catatan</label>
                        <textarea id="tolerance_note" name="tolerance_note" form="suspensionForm" class="form-control" rows="3"
                                  placeholder="Contoh: janji bayar akhir bulan">{{ old('tolerance_note') }}</textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-warning" onclick="submitTolerance()">Simpan Toleransi</button>
                </div>
            </div>
        </div>
    </div>
@endif

@endsection

@push('scripts')
<script>
(function () {
    const boxes = () => document.querySelectorAll('.service-checkbox');
    const selected = () => document.querySelectorAll('.service-checkbox:checked');
    const counter = document.getElementById('selectedCount');
    const selectAll = document.getElementById('selectAll');
    const updateCount = () => { if (counter) counter.textContent = selected().length; };

    selectAll?.addEventListener('change', function () {
        boxes().forEach((box) => { box.checked = this.checked; });
        updateCount();
    });
    boxes().forEach((box) => box.addEventListener('change', updateCount));
    updateCount();

    function requireSelection() {
        if (selected().length === 0) {
            alert('Pilih minimal satu layanan terlebih dahulu.');
            return false;
        }
        return true;
    }

    window.submitSuspension = function () {
        if (!requireSelection()) return;
        if (!confirm('Suspend ' + selected().length + ' layanan yang dipilih?')) return;
        document.getElementById('action').value = 'suspend';
        document.getElementById('suspensionForm').submit();
    };

    window.showToleranceModal = function () {
        if (!requireSelection()) return;
        new bootstrap.Modal(document.getElementById('toleranceModal')).show();
    };

    window.submitTolerance = function () {
        if (!requireSelection()) return;
        document.getElementById('action').value = 'tolerance';
        document.getElementById('suspensionForm').submit();
    };
})();
</script>
@endpush
