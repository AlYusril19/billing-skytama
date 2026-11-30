@extends('layouts.app')

@section('title', 'Review Restore')

@section('content')

<x-page-header title="Review Restore"
               subtitle="Layanan suspend. Pembayaran tidak memulihkan layanan otomatis; pilih layanan lalu setujui restore." />

<div class="alert alert-info" role="note">
    <strong>Siap restore</strong> = tidak ada lagi tagihan bersisa yang lewat {{ $suspendAfterDays }} hari dari jatuh tempo
    (pembayaran sebagian belum cukup). Layanan yang masih menunggak hanya bisa direstore dengan alasan.
    @cannot('network.actions.approve')
        Pengajuan Anda menunggu persetujuan admin.
    @endcannot
</div>

@if($candidates->isEmpty())
    <x-card>
        <x-empty text="Tidak ada layanan yang sedang suspend." />
    </x-card>
@else
    <form action="{{ route('network.restore-review.process') }}" method="POST" id="restoreForm">
        @csrf
        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h2 class="h5 mb-1">Layanan Suspend</h2>
                    <small class="text-muted"><span id="selectedCount">0</span> dari {{ $candidates->count() }} dipilih</small>
                </div>
                <button type="button" class="btn btn-success" id="restoreButton">
                    <i class="bx bx-revision me-1" aria-hidden="true"></i>{{ auth()->user()->can('network.actions.approve') ? 'Restore yang Dipilih' : 'Ajukan Restore' }}
                </button>
            </div>

            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <caption class="visually-hidden">Layanan suspend dan kelayakan restore</caption>
                    <thead>
                        <tr>
                            <th scope="col" style="width: 40px">
                                <input type="checkbox" class="form-check-input" id="selectAll" aria-label="Pilih semua layanan siap restore">
                            </th>
                            <th scope="col">Pelanggan / Layanan</th>
                            <th scope="col">Kelayakan</th>
                            <th scope="col" class="text-end">Sisa Tagihan</th>
                            <th scope="col">Jaringan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($candidates as $service)
                            <tr>
                                <td>
                                    @if($service->open_network_action)
                                        <span class="visually-hidden">Sedang diproses</span>
                                    @else
                                        <input type="checkbox" class="form-check-input service-checkbox" name="service_ids[]"
                                               value="{{ $service->id }}" id="svc-{{ $service->id }}"
                                               data-eligible="{{ $service->restore_eligible ? 1 : 0 }}"
                                               @checked(in_array($service->id, old('service_ids', [])))>
                                        <label for="svc-{{ $service->id }}" class="visually-hidden">Pilih {{ $service->customer->name }} {{ $service->service_number }}</label>
                                    @endif
                                </td>
                                <td>
                                    <a href="{{ route('customers.outstanding', $service->customer) }}" class="fw-semibold">{{ $service->customer->name }}</a>
                                    <small class="text-muted d-block">{{ $service->service_number }}</small>
                                </td>
                                <td>
                                    @if($service->restore_eligible)
                                        <span class="badge bg-label-success">Siap restore</span>
                                    @else
                                        <span class="badge bg-label-danger">Masih menunggak</span>
                                        <small class="text-muted d-block">{{ $service->restore_overdue_count }} tagihan lewat batas</small>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">@rupiah($service->restore_outstanding)</td>
                                <td>
                                    @if($service->open_network_action)
                                        <a href="{{ route('network.actions.show', $service->open_network_action) }}">
                                            <x-status-badge type="action" :status="$service->open_network_action->status" />
                                        </a>
                                    @elseif($service->isNetworkMapped())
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

            <div class="card-body border-top">
                <label for="reason" class="form-label">Alasan <span class="text-muted">(wajib bila memilih layanan yang masih menunggak)</span></label>
                <textarea id="reason" name="reason" class="form-control" rows="2" maxlength="1000"
                          placeholder="Contoh: janji bayar tanggal 30, disetujui manajer">{{ old('reason') }}</textarea>
            </div>
        </div>
    </form>
@endif

@endsection

@push('scripts')
<script>
(function () {
    const boxes = () => document.querySelectorAll('.service-checkbox');
    const selected = () => document.querySelectorAll('.service-checkbox:checked');
    const counter = document.getElementById('selectedCount');
    const update = () => { if (counter) counter.textContent = selected().length; };

    document.getElementById('selectAll')?.addEventListener('change', function () {
        // "Pilih semua" hanya memilih yang siap restore.
        boxes().forEach((box) => { box.checked = this.checked && box.dataset.eligible === '1'; });
        update();
    });
    boxes().forEach((box) => box.addEventListener('change', update));
    update();

    document.getElementById('restoreButton')?.addEventListener('click', function () {
        const chosen = Array.from(selected());
        if (chosen.length === 0) {
            alert('Pilih minimal satu layanan.');
            return;
        }
        const overdue = chosen.filter((box) => box.dataset.eligible !== '1').length;
        const reason = document.getElementById('reason');
        if (overdue > 0 && reason.value.trim() === '') {
            alert(overdue + ' layanan masih menunggak. Isi alasan untuk merestore.');
            reason.focus();
            return;
        }
        if (!confirm('Restore ' + chosen.length + ' layanan?')) return;
        document.getElementById('restoreForm').submit();
    });
})();
</script>
@endpush
