@extends('layouts.app')

@section('title', $loginsOnly ? 'Riwayat Login' : 'Riwayat Aktivitas')

@section('content')

<x-page-header
    :title="$loginsOnly ? 'Riwayat Login' : 'Riwayat Aktivitas'"
    :subtitle="$loginsOnly
        ? 'Login berhasil, login gagal, logout, dan sesi yang diakhiri sistem.'
        : 'Siapa melakukan apa, kapan, dari mana. Catatan tidak dapat diubah atau dihapus.'">
    <x-slot:actions>
        @if($loginsOnly)
            <a href="{{ route('audit-logs.index') }}" class="btn btn-outline-secondary">
                <i class="bx bx-history me-1" aria-hidden="true"></i>Riwayat Aktivitas
            </a>
        @else
            <a href="{{ route('audit-logs.logins') }}" class="btn btn-outline-secondary">
                <i class="bx bx-log-in-circle me-1" aria-hidden="true"></i>Riwayat Login
            </a>
        @endif
    </x-slot:actions>
</x-page-header>

@if($loginsOnly && isset($activeSessions))
    <x-card title="Sesi Web Aktif" subtitle="Perkiraan dari sesi yang masih berlaku (aktivitas dalam {{ config('session.lifetime') }} menit terakhir)." class="mb-4">
        @if($activeSessions->isEmpty())
            <p class="mb-0 text-muted">Tidak ada sesi aktif.</p>
        @else
            <ul class="list-unstyled mb-0">
                @foreach($activeSessions as $session)
                    <li class="mb-1">
                        <span class="fw-semibold">{{ $session->name }}</span>
                        <small class="text-muted">
                            · {{ $session->ip_address ?: '-' }}
                            · aktif {{ \Illuminate\Support\Carbon::createFromTimestamp($session->last_activity)->diffForHumans() }}
                        </small>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>
@endif

<x-filter :action="$loginsOnly ? route('audit-logs.logins') : route('audit-logs.index')">
    <div class="col-md-3">
        <label for="filter-user" class="form-label">User</label>
        <select id="filter-user" name="user_id" class="form-select">
            <option value="">Semua user</option>
            @foreach($users as $user)
                <option value="{{ $user->id }}" @selected((string) request('user_id') === (string) $user->id)>{{ $user->name }}</option>
            @endforeach
        </select>
    </div>
    @if($loginsOnly)
        <div class="col-md-2">
            <label for="filter-event" class="form-label">Kejadian</label>
            <select id="filter-event" name="event" class="form-select">
                <option value="">Semua</option>
                @foreach(['auth.login', 'auth.failed', 'auth.logout', 'auth.forced_logout', 'auth.password_changed'] as $event)
                    <option value="{{ $event }}" @selected(request('event') === $event)>{{ \App\Models\AuditLog::EVENTS[$event] }}</option>
                @endforeach
            </select>
        </div>
    @else
        <div class="col-md-2">
            <label for="filter-module" class="form-label">Modul</label>
            <select id="filter-module" name="module" class="form-select">
                <option value="">Semua modul</option>
                @foreach(\App\Models\AuditLog::MODULES as $value => $label)
                    <option value="{{ $value }}" @selected(request('module') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    @endif
    <div class="col-md-2">
        <label for="filter-date-from" class="form-label">Dari tanggal</label>
        <input id="filter-date-from" type="date" name="date_from" value="{{ request('date_from') }}" class="form-control @error('date_from') is-invalid @enderror">
    </div>
    <div class="col-md-2">
        <label for="filter-date-to" class="form-label">Sampai tanggal</label>
        <input id="filter-date-to" type="date" name="date_to" value="{{ request('date_to') }}" class="form-control @error('date_to') is-invalid @enderror">
        @error('date_to')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <x-form.search label="Cari" placeholder="Data, nama, email" col="col-md-2" />
</x-filter>

<x-table>
    <caption class="visually-hidden">{{ $loginsOnly ? 'Riwayat login' : 'Riwayat aktivitas' }}, terbaru di atas</caption>
    <thead>
        <tr>
            <th scope="col">Waktu</th>
            <th scope="col">Pelaksana</th>
            <th scope="col">Aktivitas</th>
            @unless($loginsOnly)<th scope="col">Data</th>@endunless
            <th scope="col">IP / Perangkat</th>
            <th scope="col" class="text-end">Detail</th>
        </tr>
    </thead>
    <tbody>
        @forelse($logs as $log)
            <tr>
                <td class="text-nowrap small">{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
                <td>
                    <span class="fw-semibold">{{ $log->actorLabel() }}</span>
                    @if($log->actor_type !== 'user')
                        <small class="text-muted d-block">{{ $log->actor_type === 'guest' ? 'belum login' : $log->actor_type }}</small>
                    @endif
                </td>
                <td>
                    @php($danger = in_array($log->event, ['auth.failed', 'auth.forced_logout', 'deleted', 'role.deleted'], true))
                    <span class="badge bg-label-{{ $danger ? 'danger' : 'primary' }}">{{ $log->eventLabel() }}</span>
                    <small class="text-muted d-block">
                        {{ $log->moduleLabel() }}
                        @if(isset($log->meta['channel'])) · {{ strtoupper($log->meta['channel']) }} @endif
                    </small>
                </td>
                @unless($loginsOnly)
                    <td class="small">{{ $log->description ?: '-' }}</td>
                @endunless
                <td class="small">
                    {{ $log->ip_address ?: '-' }}
                    @if($log->user_agent)
                        <span class="text-muted d-block text-truncate" style="max-width: 220px;" title="{{ $log->user_agent }}">{{ $log->user_agent }}</span>
                    @endif
                </td>
                <td class="text-end">
                    <a href="{{ route('audit-logs.show', $log) }}" class="btn btn-sm btn-outline-primary">
                        Lihat<span class="visually-hidden"> detail aktivitas {{ $log->id }}</span>
                    </a>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ $loginsOnly ? 5 : 6 }}"><x-empty text="Belum ada catatan." /></td>
            </tr>
        @endforelse
    </tbody>
</x-table>

<div class="mt-3">
    {{ $logs->links() }}
</div>

@endsection
