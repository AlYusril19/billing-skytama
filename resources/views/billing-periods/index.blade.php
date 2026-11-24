@extends('layouts.app')

@section('title', 'Periode Billing')

@section('content')

<x-page-header
    title="Periode Billing"
    subtitle="Daftar periode billing">
</x-page-header>

<div class="card">

    <div class="card-header d-flex justify-content-between align-items-center">

        <h5 class="mb-0">
            Periode Billing
        </h5>

        <a
            href="{{ route('billing-periods.create') }}"
            class="btn btn-primary">

            Tambah Periode

        </a>

    </div>

    <div class="card-body">

        @if(session('success'))

            <div class="alert alert-success">
                {{ session('success') }}
            </div>

        @endif

        <div class="table-responsive">

            <table class="table table-bordered table-hover">

                <thead>

                    <tr>
                        <th>No</th>
                        <th>Kode</th>
                        <th>Periode</th>
                        <th>Tanggal Billing</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>

                </thead>

                <tbody>

                    @forelse($periods as $period)

                        <tr>

                            <td>
                                {{ $periods->firstItem() + $loop->index }}
                            </td>

                            <td>
                                {{ $period->code }}
                            </td>

                            <td>
                                {{ $period->month }}/{{ $period->year }}
                            </td>

                            <td>
                                {{ $period->billing_date->format('d-m-Y') }}
                            </td>

                            <td>

                                @if($period->status === 'draft')

                                    <span class="badge bg-secondary">
                                        Draft
                                    </span>

                                @elseif($period->status === 'generated')

                                    <span class="badge bg-success">
                                        Generated
                                    </span>

                                @elseif($period->status === 'closed')

                                    <span class="badge bg-dark">
                                        Closed
                                    </span>

                                @endif

                            </td>

                            <td>

                                @if($period->status === 'draft')

                                    <form
                                        action="{{ route('billing-periods.generate', $period->id) }}"
                                        method="POST"
                                        class="d-inline">

                                        @csrf

                                        <button
                                            type="submit"
                                            class="btn btn-sm btn-primary">

                                            Generate

                                        </button>

                                    </form>

                                @elseif($period->status === 'generated')

                                    <span class="badge bg-success">
                                        Sudah Generated
                                    </span>

                                @endif

                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td
                                colspan="6"
                                class="text-center">

                                Belum ada periode billing.

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        {{ $periods->links() }}

    </div>

</div>

@endsection