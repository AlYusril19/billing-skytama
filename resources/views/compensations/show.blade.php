@extends('layouts.app')

@section('title', $compensation->compensation_number)

@section('content')

<x-page-header :title="$compensation->compensation_number" subtitle="{{ $compensation->customer?->name }} · {{ $compensation->service?->service_number }}">
    <x-slot:actions>
        <x-button.cancel :href="route('compensations.index')">Daftar Kompensasi</x-button.cancel>
        @can('compensations.approve')
        @if($compensation->status === 'pending')
            <form action="{{ route('compensations.approve', $compensation) }}" method="POST" class="d-inline"
                  onsubmit="return confirm('Setujui kompensasi Rp {{ number_format((float) $compensation->amount, 0, ',', '.') }}?')">
                @csrf
                <button type="submit" class="btn btn-success"><i class="bx bx-check me-1" aria-hidden="true"></i>Setujui</button>
            </form>
        @endif
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="row g-4">
    <div class="col-lg-6">
        <x-card title="Perhitungan" class="mb-4">
            <dl class="row small mb-0">
                <dt class="col-5 text-muted fw-normal">Status</dt>
                <dd class="col-7"><span class="badge bg-label-{{ ['pending' => 'warning', 'approved' => 'info', 'applied' => 'success', 'cancelled' => 'secondary'][$compensation->status] ?? 'secondary' }}">{{ $compensation->statusLabel() }}</span></dd>
                <dt class="col-5 text-muted fw-normal">Metode</dt>
                <dd class="col-7">{{ $compensation->methodLabel() }}</dd>
                <dt class="col-5 text-muted fw-normal">Periode / siklus</dt>
                <dd class="col-7">{{ $compensation->period?->code }} ({{ $compensation->cycle_start->format('d/m/Y') }} – {{ $compensation->cycle_end->format('d/m/Y') }})</dd>
                @if($compensation->method === 'downtime')
                    <dt class="col-5 text-muted fw-normal">Gangguan</dt>
                    <dd class="col-7">{{ $compensation->downtime_start->format('d/m/Y H:i') }} – {{ $compensation->downtime_end->format('d/m/Y H:i') }}<br>{{ $compensation->downtimeLabel() }}</dd>
                    <dt class="col-5 text-muted fw-normal">Rumus</dt>
                    <dd class="col-7">@rupiah($compensation->base_price) × {{ number_format($compensation->downtime_minutes, 0, ',', '.') }} ÷ {{ number_format($compensation->cycle_minutes, 0, ',', '.') }} menit</dd>
                @else
                    <dt class="col-5 text-muted fw-normal">Rumus</dt>
                    <dd class="col-7">@rupiah($compensation->base_price) × {{ rtrim(rtrim((string) $compensation->percentage, '0'), '.') }}%</dd>
                @endif
                <dt class="col-5 text-muted fw-normal">Nominal</dt>
                <dd class="col-7 fw-semibold">@rupiah($compensation->amount)</dd>
                <dt class="col-5 text-muted fw-normal">Sudah memotong</dt>
                <dd class="col-7">@rupiah($compensation->applied_amount) @if($compensation->remainingAmount() > 0 && $compensation->status === 'approved')<small class="text-muted">(sisa @rupiah($compensation->remainingAmount()) menunggu tagihan berikutnya)</small>@endif</dd>
                <dt class="col-5 text-muted fw-normal">Alasan</dt>
                <dd class="col-7">{{ $compensation->reason }}</dd>
                <dt class="col-5 text-muted fw-normal">Diajukan</dt>
                <dd class="col-7">{{ $compensation->creator?->name ?? '-' }} · {{ $compensation->created_at->format('d/m/Y H:i') }}</dd>
                @if($compensation->approved_at)
                    <dt class="col-5 text-muted fw-normal">Disetujui</dt>
                    <dd class="col-7">{{ $compensation->approver?->name ?? '-' }} · {{ $compensation->approved_at->format('d/m/Y H:i') }}</dd>
                @endif
                @if($compensation->cancelled_at)
                    <dt class="col-5 text-muted fw-normal">Dibatalkan</dt>
                    <dd class="col-7 mb-0">{{ $compensation->canceller?->name ?? '-' }} · {{ $compensation->cancelled_at->format('d/m/Y H:i') }}<br>{{ $compensation->cancel_reason }}</dd>
                @endif
            </dl>
        </x-card>

        @if($related->isNotEmpty())
            <x-card title="Bagian lain dari gangguan yang sama">
                @foreach($related as $other)
                    <a href="{{ route('compensations.show', $other) }}" class="d-block">{{ $other->compensation_number }} · {{ $other->period?->code }} · @rupiah($other->amount)</a>
                @endforeach
            </x-card>
        @endif
    </div>

    <div class="col-lg-6">
        <x-card title="Tagihan Terpotong" class="mb-4">
            @if($compensation->applications->isEmpty())
                <x-empty text="Belum memotong tagihan." />
            @else
                <table class="table table-sm mb-0">
                    <caption class="visually-hidden">Tagihan terpotong</caption>
                    <tbody>
                        @foreach($compensation->applications as $application)
                            <tr>
                                <td><a href="{{ route('billings.show', $application->billing_id) }}">{{ $application->billing?->invoice_number }}</a></td>
                                <td><x-status-badge type="billing" :status="$application->billing?->status" /></td>
                                <td class="text-end">− @rupiah($application->amount)</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </x-card>

        @can('compensations.approve')
        @if($compensation->status !== 'cancelled')
            <x-card title="Batalkan Kompensasi">
                @php($reopens = collect($effects)->where('paid', true)->isNotEmpty())
                @if($reopens && ! $canCancelPaid)
                    <p class="small mb-0"><i class="bx bx-lock-alt me-1" aria-hidden="true"></i>Potongannya sudah dipakai di tagihan yang <strong>lunas</strong>. Hanya superadmin yang bisa membatalkannya.</p>
                @else
                <p class="small text-muted">Kompensasi yang salah dibatalkan dulu, lalu diajukan ulang dengan data yang benar.</p>
                @if($effects)
                    <div class="alert alert-warning small" role="status">
                        <strong>Setelah dibatalkan:</strong>
                        <ul class="mb-0 ps-3">
                            @foreach($effects as $effect)
                                <li>Tagihan {{ $effect['billing']->invoice_number }}: @rupiah($effect['before']) → <strong>@rupiah($effect['after'])</strong>@if($effect['paid']), kembali belum lunas dengan kekurangan <strong>@rupiah($effect['outstanding'])</strong> (jatuh tempo {{ $effect['billing']->due_date->format('d/m/Y') }})@endif.</li>
                            @endforeach
                            <li>Saldo deposit pelanggan, bila ada, otomatis dipakai untuk kekurangannya.</li>
                            @if($reopens)<li>Pembayaran yang sudah masuk tidak berubah.</li>@endif
                        </ul>
                    </div>
                @endif
                <form action="{{ route('compensations.cancel', $compensation) }}" method="POST" novalidate
                      @if($reopens) onsubmit="return confirm('Batalkan kompensasi ini? Tagihan yang sudah lunas akan kembali belum lunas.')" @endif>
                    @csrf
                    <x-form.textarea name="cancel_reason" label="Alasan pembatalan" required rows="2"></x-form.textarea>
                    <button type="submit" class="btn btn-outline-danger">Batalkan</button>
                </form>
                @endif
            </x-card>
        @endif
        @endcan
    </div>
</div>

@endsection
