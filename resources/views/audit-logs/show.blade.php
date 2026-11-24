@extends('layouts.app')

@section('title', 'Detail Aktivitas')

@section('content')

@php
    $format = function ($value) {
        if ($value === null || $value === '') return '—';
        if (is_bool($value)) return $value ? 'ya' : 'tidak';
        if (is_array($value)) return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        return (string) $value;
    };
@endphp

<x-page-header title="Detail Aktivitas #{{ $log->id }}" :subtitle="$log->eventLabel().' · '.$log->moduleLabel()">
    <x-slot:actions>
        <x-button.cancel :href="$log->module === 'auth' ? route('audit-logs.logins') : route('audit-logs.index')">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<div class="row g-4">
    <div class="col-lg-4">
        <x-card title="Ringkasan">
            <dl class="mb-0">
                <dt>Waktu</dt>
                <dd>{{ $log->created_at->translatedFormat('d F Y, H:i:s') }}</dd>
                <dt>Pelaksana</dt>
                <dd>{{ $log->actorLabel() }} <small class="text-muted">({{ $log->actor_type }})</small></dd>
                <dt>Aktivitas</dt>
                <dd>{{ $log->eventLabel() }} <small class="text-muted">({{ $log->event }})</small></dd>
                @if($log->description)
                    <dt>Data</dt>
                    <dd>{{ $log->description }}</dd>
                @endif
                @if($log->auditable_type)
                    <dt>Objek</dt>
                    <dd>{{ class_basename($log->auditable_type) }} #{{ $log->auditable_id }}</dd>
                @endif
                <dt>IP</dt>
                <dd>{{ $log->ip_address ?: '-' }}</dd>
                <dt>Perangkat</dt>
                <dd class="small text-break">{{ $log->user_agent ?: '-' }}</dd>
                @if($log->url)
                    <dt>Request</dt>
                    <dd class="small text-break mb-0">{{ $log->method }} {{ $log->url }}</dd>
                @endif
            </dl>
        </x-card>
    </div>

    <div class="col-lg-8">
        @php($changes = $log->changes())
        <x-card title="Perubahan Data" subtitle="Nilai sebelum dan sesudah. Data sensitif disembunyikan.">
            @if($changes === [])
                <p class="text-muted mb-0">Tidak ada perubahan data yang tercatat untuk aktivitas ini.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <caption class="visually-hidden">Perubahan per kolom</caption>
                        <thead>
                            <tr>
                                <th scope="col">Kolom</th>
                                <th scope="col">Sebelum</th>
                                <th scope="col">Sesudah</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($changes as $row)
                                <tr>
                                    <th scope="row" class="fw-semibold">{{ $row['field'] }}</th>
                                    <td class="text-danger"><pre class="mb-0 small text-wrap" style="white-space: pre-wrap; font-family: inherit;">{{ $format($row['old']) }}</pre></td>
                                    <td class="text-success"><pre class="mb-0 small text-wrap" style="white-space: pre-wrap; font-family: inherit;">{{ $format($row['new']) }}</pre></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>

        @if($log->meta)
            <x-card title="Keterangan Tambahan" class="mt-4">
                <dl class="mb-0">
                    @foreach($log->meta as $key => $value)
                        <dt>{{ $key }}</dt>
                        <dd><pre class="mb-0 small text-wrap" style="white-space: pre-wrap; font-family: inherit;">{{ $format($value) }}</pre></dd>
                    @endforeach
                </dl>
            </x-card>
        @endif
    </div>
</div>

@endsection
