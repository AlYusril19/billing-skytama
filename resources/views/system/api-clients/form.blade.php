@extends('layouts.app')

@php($editing = $client->exists)
@section('title', $editing ? 'Ubah Klien API' : 'Tambah Klien API')

@section('content')

<x-page-header :title="$editing ? 'Klien API: '.$client->name : 'Tambah klien API'"
               subtitle="API key project dibuat acak, ditampilkan sekali, dan disimpan sebagai hash.">
    <x-slot:actions>
        <a href="{{ route('system.api-clients.index') }}" class="btn btn-outline-secondary">Kembali</a>
    </x-slot:actions>
</x-page-header>

@if(session('api_client_key'))
    <div class="alert alert-warning" role="alert">
        <p class="fw-semibold mb-2"><i class="bx bx-key me-1" aria-hidden="true"></i>API key project — salin sekarang, tidak akan ditampilkan lagi:</p>
        <div class="input-group">
            <input type="text" class="form-control font-monospace" id="new-api-key" value="{{ session('api_client_key') }}" readonly aria-label="API key baru">
            <button type="button" class="btn btn-outline-dark" id="copy-api-key">Salin</button>
        </div>
        <small class="d-block mt-2">Pakai sebagai header <code>X-API-Key</code> di project <strong>{{ $client->code }}</strong>.</small>
    </div>
@endif

@php($checked = old('permissions', $client->permissionList()))

<form method="POST" action="{{ $editing ? route('system.api-clients.update', $client) : route('system.api-clients.store') }}" novalidate>
    @csrf
    @if($editing) @method('PUT') @endif

    <div class="card mb-4">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label for="code" class="form-label">Kode project</label>
                    <input type="text" id="code" name="code" value="{{ old('code', $client->code) }}" required maxlength="40"
                           class="form-control @error('code') is-invalid @enderror" placeholder="web-teknisi" aria-describedby="code-help">
                    <div id="code-help" class="form-text">Huruf kecil, angka, - atau _. Muncul di riwayat aktivitas.</div>
                    @error('code')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-8">
                    <label for="name" class="form-label">Nama</label>
                    <input type="text" id="name" name="name" value="{{ old('name', $client->name) }}" required maxlength="100"
                           class="form-control @error('name') is-invalid @enderror" placeholder="Web Teknisi">
                    @error('name')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                    <label for="description" class="form-label">Keterangan <span class="text-muted">(opsional)</span></label>
                    <input type="text" id="description" name="description" value="{{ old('description', $client->description) }}" maxlength="255"
                           class="form-control @error('description') is-invalid @enderror">
                    @error('description')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-8">
                    <label for="allowed_ips" class="form-label">Whitelist IP <span class="text-muted">(opsional)</span></label>
                    <textarea id="allowed_ips" name="allowed_ips" rows="2" class="form-control @error('allowed_ips') is-invalid @enderror @error('allowed_ips.*') is-invalid @enderror"
                              placeholder="mis. 103.10.20.30, 10.0.0.0/24" aria-describedby="ips-help">{{ old('allowed_ips', implode(', ', $client->ipList())) }}</textarea>
                    <div id="ips-help" class="form-text">IP / CIDR server project, dipisah koma atau baris baru. Kosong = semua IP.</div>
                    @error('allowed_ips')<div class="invalid-feedback" role="alert">{{ $message }}</div>@enderror
                    @foreach($errors->get('allowed_ips.*') as $messages)<div class="invalid-feedback d-block" role="alert">{{ $messages[0] }}</div>@endforeach
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <div class="form-check form-switch">
                        <input type="hidden" name="is_active" value="0">
                        <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" @checked(old('is_active', $client->is_active))>
                        <label class="form-check-label" for="is_active">Aktif (key bisa dipakai)</label>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h2 class="h5 mb-0">Hak akses project</h2>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-select="view">Hanya baca (*.view)</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-select="none">Kosongkan</button>
            </div>
        </div>
        <div class="card-body">
            <p class="small text-muted">Berikan seperlunya. Route API di luar centangan ditolak (HTTP 403).</p>
            @error('permissions')<div class="alert alert-danger small" role="alert">{{ $message }}</div>@enderror
            <div class="row g-3">
                @foreach($groups as $groupKey => $group)
                    <div class="col-md-6 col-xl-4">
                        <fieldset class="border rounded p-3 h-100">
                            <legend class="h6 float-none w-auto mb-2">{{ $group['label'] }}</legend>
                            @foreach($group['permissions'] as $permission => $label)
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $permission }}"
                                           id="perm-{{ $permission }}" @checked(in_array($permission, $checked, true))>
                                    <label class="form-check-label small" for="perm-{{ $permission }}">{{ $label }} <code class="text-muted">{{ $permission }}</code></label>
                                </div>
                            @endforeach
                        </fieldset>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="d-flex gap-2 mb-4">
        <button type="submit" class="btn btn-primary"><i class="bx bx-save me-1" aria-hidden="true"></i>{{ $editing ? 'Simpan' : 'Buat & tampilkan API key' }}</button>
        <a href="{{ route('system.api-clients.index') }}" class="btn btn-outline-secondary">Batal</a>
    </div>
</form>

@if($editing)
    <div class="card border-danger mb-4">
        <div class="card-body d-flex flex-wrap gap-3 align-items-center justify-content-between">
            <div class="small">
                Key saat ini: <code>{{ $client->key_prefix }}…</code>
                @if($client->key_rotated_at) · dibuat {{ $client->key_rotated_at->format('d/m/Y H:i') }}@endif
                @if($client->last_used_at) · terakhir dipakai {{ $client->last_used_at->format('d/m/Y H:i') }} dari {{ $client->last_used_ip }}@endif
            </div>
            <div class="d-flex gap-2">
                <form method="POST" action="{{ route('system.api-clients.regenerate', $client) }}"
                      onsubmit="return confirm('Buat API key baru untuk {{ $client->code }}? Key lama langsung tidak berlaku.')">
                    @csrf
                    <button type="submit" class="btn btn-outline-warning"><i class="bx bx-refresh me-1" aria-hidden="true"></i>Ganti API key</button>
                </form>
                <form method="POST" action="{{ route('system.api-clients.destroy', $client) }}"
                      onsubmit="return confirm('Hapus klien API {{ $client->code }}? API key-nya langsung tidak berlaku.')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger"><i class="bx bx-trash me-1" aria-hidden="true"></i>Hapus</button>
                </form>
            </div>
        </div>
    </div>
@endif

@endsection

@push('scripts')
<script>
    (function () {
        const copy = document.getElementById('copy-api-key');
        if (copy) {
            copy.addEventListener('click', function () {
                const input = document.getElementById('new-api-key');
                input.select();
                (navigator.clipboard ? navigator.clipboard.writeText(input.value) : Promise.reject()).catch(() => document.execCommand('copy'));
                copy.textContent = 'Tersalin';
            });
        }
        document.querySelectorAll('[data-select]').forEach(function (button) {
            button.addEventListener('click', function () {
                const onlyView = button.dataset.select === 'view';
                document.querySelectorAll('input[name="permissions[]"]').forEach(function (box) {
                    box.checked = onlyView && box.value.endsWith('.view') && box.value !== 'audit.view';
                });
            });
        });
    })();
</script>
@endpush
