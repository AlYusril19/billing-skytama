@extends('layouts.app')

@section('content')

<div class="container-fluid">

    <x-page-header
        title="Suspension Review"
        subtitle="Daftar layanan yang perlu ditinjau karena tunggakan"
    />

    @if(session('success'))

        <div class="alert alert-success">
            {{ session('success') }}
        </div>

    @endif


    @if($candidates->count() > 0)

        <form
            action="{{ route('billings.suspension-review.process') }}"
            method="POST"
            id="suspensionForm"
        >

            @csrf

            <input
                type="hidden"
                name="action"
                id="action"
                value=""
            >

            <div class="card">

                <div class="card-header">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>
                            <h5 class="mb-1">
                                Kandidat Suspend
                            </h5>

                            <small class="text-muted">
                                {{ $candidates->count() }}
                                layanan perlu ditinjau
                            </small>
                        </div>

                        <div>

                            <button
                                type="button"
                                class="btn btn-danger"
                                onclick="submitSuspension('suspend')"
                            >
                                Suspend yang Dipilih
                            </button>

                            <button
                                type="button"
                                class="btn btn-warning"
                                onclick="showToleranceModal()"
                            >
                                Beri Toleransi
                            </button>

                        </div>

                    </div>

                </div>


                <div class="table-responsive">

                    <table class="table table-hover mb-0">

                        <thead>

                            <tr>

                                <th style="width: 40px;">
                                    <input
                                        type="checkbox"
                                        class="form-check-input"
                                        id="selectAll"
                                    >
                                </th>

                                <th>Pelanggan</th>

                                <th>Layanan</th>

                                <th>Invoice</th>

                                <th>Jatuh Tempo</th>

                                <th>Overdue</th>

                                <th>Outstanding</th>

                            </tr>

                        </thead>

                        <tbody>

                            @foreach($candidates as $service)

                                <tr>

                                    <td>

                                        <input
                                            type="checkbox"
                                            class="form-check-input service-checkbox"
                                            name="service_ids[]"
                                            value="{{ $service->id }}"
                                        >

                                    </td>

                                    <td>

                                        <strong>
                                            {{ $service->customer->name }}
                                        </strong>

                                    </td>

                                    <td>
                                        {{ $service->service_number }}
                                    </td>

                                    <td>

                                        <a
                                            href="{{ route(
                                                'billings.show',
                                                $service->suspension_billing
                                            ) }}"
                                        >
                                            {{ $service->suspension_billing->invoice_number }}
                                        </a>

                                    </td>

                                    <td>
                                        {{ $service->suspension_billing->due_date->format('d/m/Y') }}
                                    </td>

                                    <td>

                                        <span class="badge bg-danger">

                                            {{ $service->suspension_days_overdue }}
                                            hari

                                        </span>

                                    </td>

                                    <td>

                                        <strong>

                                            Rp {{ number_format(
                                                $service->suspension_outstanding,
                                                0,
                                                ',',
                                                '.'
                                            ) }}

                                        </strong>

                                    </td>

                                </tr>

                            @endforeach

                        </tbody>

                    </table>

                </div>

            </div>

        </form>

    @else

        <div class="card">

            <div class="card-body text-center py-5">

                <h5>
                    Tidak ada layanan yang perlu disuspend.
                </h5>

                <p class="text-muted mb-0">
                    Semua layanan masih dalam batas pembayaran
                    atau memiliki toleransi aktif.
                </p>

            </div>

        </div>

    @endif

</div>


{{-- Tolerance Modal --}}
<div
    class="modal fade"
    id="toleranceModal"
    tabindex="-1"
>

    <div class="modal-dialog">

        <div class="modal-content">

            <div class="modal-header">

                <h5 class="modal-title">
                    Berikan Toleransi
                </h5>

                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="modal"
                ></button>

            </div>

            <div class="modal-body">

                <div class="mb-3">

                    <label class="form-label">
                        Toleransi Sampai
                    </label>

                    <input
                        type="date"
                        name="tolerance_until"
                        form="suspensionForm"
                        class="form-control"
                        min="{{ now()->toDateString() }}"
                        required
                    >

                </div>

                <div class="mb-3">

                    <label class="form-label">
                        Catatan
                    </label>

                    <textarea
                        name="tolerance_note"
                        form="suspensionForm"
                        class="form-control"
                        rows="3"
                        placeholder="Contoh: Janji bayar akhir bulan"
                    ></textarea>

                </div>

            </div>

            <div class="modal-footer">

                <button
                    type="button"
                    class="btn btn-secondary"
                    data-bs-dismiss="modal"
                >
                    Batal
                </button>

                <button
                    type="button"
                    class="btn btn-warning"
                    onclick="submitTolerance()"
                >
                    Simpan Toleransi
                </button>

            </div>

        </div>

    </div>

</div>


@push('scripts')

<script>

    document.getElementById('selectAll')?.addEventListener(
        'change',
        function () {

            document
                .querySelectorAll('.service-checkbox')
                .forEach(function (checkbox) {

                    checkbox.checked = this.checked;

                }, this);

        }
    );


    function getSelectedServices()
    {
        return document.querySelectorAll(
            '.service-checkbox:checked'
        );
    }


    function submitSuspension(action)
    {
        const selected = getSelectedServices();

        if (selected.length === 0) {

            alert('Pilih minimal satu layanan.');

            return;
        }

        if (
            !confirm(
                'Suspend layanan yang dipilih?'
            )
        ) {
            return;
        }

        document.getElementById('action').value = action;

        document.getElementById('suspensionForm').submit();
    }


    function showToleranceModal()
    {
        const selected = getSelectedServices();

        if (selected.length === 0) {

            alert('Pilih minimal satu layanan.');

            return;
        }

        const modal = new bootstrap.Modal(
            document.getElementById('toleranceModal')
        );

        modal.show();
    }


    function submitTolerance()
    {
        const selected = getSelectedServices();

        if (selected.length === 0) {

            alert('Pilih minimal satu layanan.');

            return;
        }

        document.getElementById('action').value = 'tolerance';

        document.getElementById('suspensionForm').submit();
    }

</script>

@endpush

@endsection