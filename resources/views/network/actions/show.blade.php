@extends('layouts.app')

@section('title', 'Detail Tindakan Jaringan')

@section('content')

@php
    $service = $action->service;
    $stateRows = [
        'profile' => 'Profile',
        'disabled' => 'Disabled',
        'sessions' => 'Sesi aktif',
        'address' => 'IP',
    ];
    $formatState = fn ($value) => is_bool($value) ? ($value ? 'ya' : 'tidak') : ($value ?? '-');
@endphp

<x-page-header :title="$action->typeLabel().' · '.($service?->service_number ?? '-')"
               :subtitle="($service?->customer?->name ?? '-').' · PPPoE '.$action->pppoe_username.' @ '.($action->router?->name ?? '-')">
    <x-slot:actions>
        <a href="{{ route('network.actions.index') }}" class="btn btn-outline-secondary">
            <i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Kembali
        </a>
        @can('network.actions.approve')
            @if($action->status === 'pending_approval')
                <form action="{{ route('network.actions.approve', $action) }}" method="POST" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-primary"><i class="bx bx-check me-1" aria-hidden="true"></i>Setujui &amp; Jalankan</button>
                </form>
            @endif
            @if(in_array($action->status, ['pending_approval', 'approved'], true))
                <form action="{{ route('network.actions.cancel', $action) }}" method="POST" class="d-inline"
                      onsubmit="return confirm('Batalkan tindakan ini?');">
                    @csrf
                    <button type="submit" class="btn btn-outline-danger">Batalkan</button>
                </form>
            @endif
            @if($action->status === 'failed')
                <form action="{{ route('network.actions.retry', $action) }}" method="POST" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-warning"><i class="bx bx-revision me-1" aria-hidden="true"></i>Ulangi</button>
                </form>
            @endif
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="row g-4">
    <div class="col-lg-5">
        <x-card title="Ringkasan" class="mb-4">
            <dl class="row mb-0">
                <dt class="col-5">Status</dt>
                <dd class="col-7"><x-status-badge type="action" :status="$action->status" /></dd>
                <dt class="col-5">Metode</dt>
                <dd class="col-7">{{ match ($action->method) { 'profile' => 'Ganti ke profile isolir', 'disable' => 'Disable secret', default => '-' } }}</dd>
                <dt class="col-5">Sumber</dt>
                <dd class="col-7">{{ $action->sourceLabel() }}</dd>
                <dt class="col-5">Alasan</dt>
                <dd class="col-7">{{ $action->reason ?: '-' }}</dd>
                <dt class="col-5">Diajukan</dt>
                <dd class="col-7">{{ $action->requester?->name ?? 'Sistem' }} · {{ $action->created_at->format('d/m/Y H:i') }}</dd>
                <dt class="col-5">Disetujui</dt>
                <dd class="col-7">{{ $action->approved_at ? ($action->approver?->name ?? 'Sistem').' · '.$action->approved_at->format('d/m/Y H:i') : '-' }}</dd>
                <dt class="col-5">Percobaan</dt>
                <dd class="col-7">{{ $action->attempts }}@if($action->next_attempt_at) · berikutnya {{ $action->next_attempt_at->format('H:i') }}@endif</dd>
                <dt class="col-5">Terverifikasi</dt>
                <dd class="col-7">{{ $action->verified_at?->format('d/m/Y H:i:s') ?? '-' }}</dd>
                @if($action->billing_snapshot)
                    <dt class="col-5">Sisa tagihan saat diajukan</dt>
                    <dd class="col-7">@rupiah($action->billing_snapshot['outstanding'] ?? 0)@if(!empty($action->billing_snapshot['override'])) <span class="badge bg-label-warning">override</span>@endif</dd>
                @endif
            </dl>
            @if($action->error)
                <div class="alert alert-{{ $action->status === 'failed' ? 'danger' : 'secondary' }} mt-3 mb-0" role="note">{{ $action->error }}</div>
            @endif
        </x-card>

        <x-card title="Kondisi Router">
            <table class="table table-sm mb-0">
                <caption class="visually-hidden">Kondisi secret sebelum dan sesudah tindakan</caption>
                <thead>
                    <tr><th scope="col"></th><th scope="col">Sebelum</th><th scope="col">Sesudah</th></tr>
                </thead>
                <tbody>
                    @foreach($stateRows as $key => $label)
                        <tr>
                            <th scope="row" class="fw-normal">{{ $label }}</th>
                            <td>{{ $formatState($action->before_state[$key] ?? null) }}</td>
                            <td>{{ $formatState($action->after_state[$key] ?? null) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-card>
    </div>

    <div class="col-lg-7">
        <x-card title="Log Eksekusi" subtitle="Setiap langkah tercatat; kredensial router tidak pernah disimpan.">
            <ol class="list-unstyled mb-0">
                @forelse($action->logs as $log)
                    <li class="d-flex gap-3 border-bottom py-2">
                        <span class="text-muted small text-nowrap">{{ $log->created_at?->format('H:i:s') }}</span>
                        <div>
                            <span class="badge bg-label-{{ ['error' => 'danger', 'warning' => 'warning'][$log->level] ?? 'secondary' }} me-1">{{ $log->step }}</span>
                            {{ $log->message }}
                        </div>
                    </li>
                @empty
                    <li class="text-muted">Belum ada log.</li>
                @endforelse
            </ol>
        </x-card>
    </div>
</div>

@endsection
