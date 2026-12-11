@extends('layouts.app')

@section('title', 'Klien API')

@section('content')

<x-page-header title="Klien API (project)"
               subtitle="Setiap web / aplikasi yang mengambil data Billing memakai API key sendiri dengan hak akses terbatas.">
    <x-slot:actions>
        <a href="{{ route('system.api-clients.create') }}" class="btn btn-primary"><i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah project</a>
    </x-slot:actions>
</x-page-header>

<div class="alert alert-info small" role="note">
    Project mengirim header <code>X-API-Key: &lt;key project&gt;</code> ke <code>{{ url('/api/v1') }}</code>.
    Aksi lewat key project tercatat di Riwayat Aktivitas atas nama project-nya.
    @if($envKeyActive)
        Key lama dari <code>.env</code> (<code>BILLING_API_KEY</code>) <strong>masih aktif</strong> sebagai cadangan
        ({{ count($envPermissions) }} hak akses). Setelah semua integrasi pindah ke key project, kosongkan <code>BILLING_API_KEY</code> di server.
    @else
        Key lama dari <code>.env</code> tidak diisi (nonaktif).
    @endif
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <caption class="visually-hidden">Daftar klien API</caption>
            <thead>
                <tr>
                    <th scope="col">Project</th>
                    <th scope="col">API key</th>
                    <th scope="col">Hak akses</th>
                    <th scope="col">Whitelist IP</th>
                    <th scope="col">Terakhir dipakai</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($clients as $client)
                    <tr>
                        <td>
                            <a href="{{ route('system.api-clients.edit', $client) }}" class="fw-semibold">{{ $client->name }}</a>
                            <small class="d-block text-muted"><code>{{ $client->code }}</code>@if($client->description) · {{ $client->description }}@endif</small>
                        </td>
                        <td><code>{{ $client->key_prefix }}…</code></td>
                        <td><span class="badge bg-label-info">{{ count($client->permissionList()) }} izin</span></td>
                        <td class="small">{{ $client->ipList() ? implode(', ', $client->ipList()) : 'Semua IP' }}</td>
                        <td class="small">
                            @if($client->last_used_at)
                                {{ $client->last_used_at->format('d/m/Y H:i') }}<small class="d-block text-muted">{{ $client->last_used_ip }}</small>
                            @else
                                <span class="text-muted">Belum pernah</span>
                            @endif
                        </td>
                        <td>
                            <span class="badge {{ $client->is_active ? 'bg-label-success' : 'bg-label-secondary' }}">{{ $client->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                        </td>
                        <td class="text-end text-nowrap">
                            <form method="POST" action="{{ route('system.api-clients.toggle', $client) }}" class="d-inline">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-secondary">{{ $client->is_active ? 'Nonaktifkan' : 'Aktifkan' }}<span class="visually-hidden"> {{ $client->name }}</span></button>
                            </form>
                            <a href="{{ route('system.api-clients.edit', $client) }}" class="btn btn-sm btn-outline-primary">Ubah<span class="visually-hidden"> {{ $client->name }}</span></a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">Belum ada project. Tambahkan mis. <code>web-teknisi</code> dan <code>web-finance</code>.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@endsection
