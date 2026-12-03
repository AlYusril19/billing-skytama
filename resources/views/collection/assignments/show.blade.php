@extends('layouts.app')

@section('title', 'Penugasan '.$assignment->customer?->name)

@section('content')

<x-page-header :title="'Penugasan: '.$assignment->customer?->displayName()" :subtitle="'Periode '.$assignment->period?->code.' · '.($assignment->village_name ?: 'tanpa desa')">
    <x-slot:actions>
        <x-button.cancel :href="route('collection.assignments.index', ['periode' => $assignment->billing_period_id])">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<div class="row g-3">
    <div class="col-lg-8">
        <x-card title="Ringkasan">
            <div class="row g-3 small">
                <div class="col-6 col-md-3"><span class="text-muted d-block">Petugas</span><strong>{{ $assignment->collector?->name ?? 'Belum ada' }}</strong><span class="d-block text-muted">{{ \App\Models\CollectionAssignment::SOURCES[$assignment->source] }}</span></div>
                <div class="col-6 col-md-3"><span class="text-muted d-block">Tanggung jawab</span><strong>@rupiah($stats['responsibility'])</strong></div>
                <div class="col-6 col-md-3"><span class="text-muted d-block">Outstanding</span><strong>@rupiah($stats['outstanding'])</strong></div>
                <div class="col-6 col-md-3"><span class="text-muted d-block">Terkumpul petugas</span><strong>@rupiah($stats['collected'])</strong>
                    @if($stats['other_channels'] > 0)<span class="d-block text-muted">Jalur lain: @rupiah($stats['other_channels'])</span>@endif</div>
                <div class="col-12">
                    @include('collection.partials.state-badge', ['state' => $stats['state']])
                    <span class="badge bg-label-info">{{ $assignment->visitLabel() }}</span>
                    @unless($assignment->isActive())<span class="badge bg-label-dark">Ditutup: {{ \App\Models\CollectionAssignment::END_REASONS[$assignment->end_reason] ?? $assignment->end_reason }}</span>@endunless
                </div>
                @if($assignment->notes)<div class="col-12"><span class="text-muted">Catatan admin:</span> {{ $assignment->notes }}</div>@endif
            </div>
        </x-card>

        <x-card title="Billing dalam penugasan" class="mt-3">
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Invoice</th><th>Layanan</th><th>Status</th><th class="text-end">Saat ditugaskan</th><th class="text-end">Outstanding kini</th></tr></thead>
                    <tbody>
                        @foreach($assignment->billings as $b)
                            <tr>
                                <td>@can('billings.view')<a href="{{ route('billings.show', $b) }}">{{ $b->invoice_number }}</a>@else{{ $b->invoice_number }}@endcan</td>
                                <td>{{ $b->service_number }}</td>
                                <td><x-status-badge type="billing" :status="$b->status" /></td>
                                <td class="text-end">@rupiah($b->pivot->outstanding_snapshot)</td>
                                <td class="text-end">@rupiah($b->outstandingAmount())</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>

        <x-card title="Setoran" class="mt-3">
            <ul class="list-unstyled small mb-0">
                @forelse($assignment->receipts->sortByDesc('id') as $r)
                    <li class="mb-2">#{{ $r->id }} · {{ $r->received_at->format('d/m/Y') }} · @rupiah($r->amount) oleh {{ $r->collector?->name }} ·
                        <span class="badge bg-label-{{ ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'][$r->status] }}">{{ \App\Models\CollectionReceipt::STATUSES[$r->status] }}</span>
                        @if($r->reviewer) oleh {{ $r->reviewer->name }} @endif
                        @if($r->review_note)<span class="d-block text-muted">{{ $r->review_note }}</span>@endif
                    </li>
                @empty
                    <li class="text-muted">Belum ada setoran.</li>
                @endforelse
            </ul>
        </x-card>

        <x-card title="Kunjungan" class="mt-3">
            <ul class="list-unstyled small mb-0">
                @forelse($assignment->visits->sortByDesc('visited_at') as $v)
                    <li class="mb-2"><strong>{{ $v->statusLabel() }}</strong> · {{ $v->visited_at->format('d/m/Y H:i') }} · {{ $v->collector?->name }}
                        @if($v->promised_date) · janji {{ $v->promised_date->format('d/m/Y') }} @endif
                        @if($v->reason)<span class="d-block text-muted">Alasan: {{ $v->reason }}</span>@endif
                        @if($v->notes)<span class="d-block text-muted">{{ $v->notes }}</span>@endif
                        <a href="{{ route('comments.show', ['kunjungan', $v->id]) }}" class="d-inline-block mt-1"><i class="bx bx-message-rounded-dots" aria-hidden="true"></i> Diskusi kunjungan</a>
                    </li>
                @empty
                    <li class="text-muted">Belum ada kunjungan.</li>
                @endforelse
            </ul>
        </x-card>
    </div>

    <div class="col-lg-4">
        @if($assignment->isActive())
            @can('collection.reassign')
                @if($pic && $pic->collector_user_id !== $assignment->collector_user_id)
                    <form action="{{ route('collection.assignments.move', $assignment) }}" method="POST" class="card mb-3 border-primary">
                        @csrf
                        <input type="hidden" name="collector_user_id" value="{{ $pic->collector_user_id }}">
                        <div class="card-body">
                            <h2 class="h6">Kembalikan ke PIC desa</h2>
                            <p class="small text-muted">PIC {{ $assignment->village_name }}: <strong>{{ $pic->collector?->name }}</strong>.</p>
                            <button class="btn btn-outline-primary w-100">Kembalikan ke {{ $pic->collector?->name }}</button>
                        </div>
                    </form>
                @endif
                <form action="{{ route('collection.assignments.move', $assignment) }}" method="POST" class="card mb-3">
                    @csrf
                    <div class="card-body">
                        <h2 class="h6">Penugasan darurat ke petugas lain</h2>
                        <p class="small text-muted">Hanya berlaku untuk periode {{ $assignment->period?->code }}; periode berikutnya kembali ke PIC desa.</p>
                        <x-form.select class="js-select2" name="collector_user_id" label="Petugas baru" required :options="$collectors->where('id', '!=', $assignment->collector_user_id)->pluck('name', 'id')->all()" />
                        <x-form.input name="notes" label="Catatan" maxlength="500" />
                        <button class="btn btn-primary w-100">Pindahkan</button>
                        <p class="small text-muted mt-2 mb-0">Pencapaian petugas lama tidak berubah; petugas baru mulai dari outstanding saat ini.</p>
                    </div>
                </form>
            @endcan
            @can('collection.assign')
                <form action="{{ route('collection.assignments.exclude', $assignment) }}" method="POST" class="card mb-3" onsubmit="return confirm('Keluarkan pelanggan dari daftar penagihan periode ini?')">
                    @csrf
                    <div class="card-body">
                        <h2 class="h6">Keluarkan dari daftar</h2>
                        <x-form.input name="notes" label="Alasan" required maxlength="500" />
                        <button class="btn btn-outline-danger w-100">Keluarkan</button>
                    </div>
                </form>
            @endcan
        @endif

        <x-card title="Riwayat penugasan periode ini">
            <ol class="small ps-3 mb-0">
                @foreach($history as $h)
                    <li class="mb-2">
                        <strong>{{ $h->collector?->name ?? 'Belum ada petugas' }}</strong> ({{ \App\Models\CollectionAssignment::SOURCES[$h->source] }})
                        <span class="d-block text-muted">{{ $h->assigned_at->format('d/m/Y H:i') }} oleh {{ $h->assigner?->name ?? 'sistem' }} · @rupiah($h->responsibility_amount)</span>
                        @if($h->ended_at)<span class="d-block text-muted">Ditutup {{ $h->ended_at->format('d/m/Y H:i') }} — {{ \App\Models\CollectionAssignment::END_REASONS[$h->end_reason] ?? $h->end_reason }}</span>@endif
                    </li>
                @endforeach
            </ol>
        </x-card>
    </div>
</div>

<x-comments :subject="$assignment" title="Diskusi & evaluasi penugasan" />

@include('collection.partials.select2')

@endsection
