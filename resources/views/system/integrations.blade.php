@extends('layouts.app')

@section('title', 'Koneksi API')

@section('content')

<x-page-header title="Koneksi API"
               subtitle="Alamat, kredensial & batas waktu koneksi Billing ke sistem lain. Nilai di sini menimpa .env; field kosong = memakai .env.">
    <x-slot:actions>
        <a href="{{ route('system.api-clients.index') }}" class="btn btn-outline-primary"><i class="bx bx-key me-1" aria-hidden="true"></i>Klien API (project)</a>
    </x-slot:actions>
</x-page-header>

<div class="alert alert-info small" role="note">
    Token / API key disimpan terenkripsi dan tidak pernah ditampilkan ulang utuh — isi kolomnya hanya untuk mengganti.
    Perubahan berlaku langsung tanpa restart dan tercatat di Riwayat Aktivitas (tanpa nilai rahasia).
    Darurat dari server: <code>php artisan integrations:reset all</code> untuk kembali ke .env.
    Koneksi Gudang (login) tetap diatur di <code>.env</code> server (<code>APP_URL_API</code>).
</div>

@foreach($connections as $service => $connection)
    @php
        $bag = $errors->getBag($service);
        $useOld = session('open_integration') === $service;
        $test = $tests[$service] ?? null;
    @endphp
    <div class="card mb-4" id="koneksi-{{ $service }}">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h2 class="h5 mb-0"><i class="bx {{ $connection['icon'] }} me-1" aria-hidden="true"></i>{{ $connection['label'] }}</h2>
            @if($connection['uses_web'])
                <span class="badge bg-label-primary">Sebagian diatur dari web</span>
            @else
                <span class="badge bg-label-secondary">Memakai .env</span>
            @endif
        </div>
        <div class="card-body">
            <p class="small text-muted">{{ $connection['description'] }}</p>

            @if($test)
                <div class="alert {{ $test['ok'] ? 'alert-success' : 'alert-danger' }} small" role="status">
                    <i class="bx {{ $test['ok'] ? 'bx-check-circle' : 'bx-x-circle' }} me-1" aria-hidden="true"></i>
                    <strong>Tes koneksi {{ $test['ok'] ? 'berhasil' : 'gagal' }}:</strong> {{ $test['message'] }}
                </div>
            @endif

            @if($bag->any())
                <div class="alert alert-danger small" role="alert">
                    <ul class="mb-0">@foreach($bag->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
                </div>
            @endif

            <form method="POST" action="{{ route('system.integrations.update', $service) }}" novalidate>
                @csrf
                @method('PUT')

                <div class="row g-3">
                    @foreach($connection['fields'] as $key => $field)
                        @php
                            $id = $service.'-'.$key;
                            $value = $useOld ? old($key, $field['web_value']) : $field['web_value'];
                            $envText = $field['env_display'] ?? 'kosong';
                        @endphp
                        <div class="col-md-6">
                            <label for="{{ $id }}" class="form-label">{{ $field['label'] }}</label>

                            @if($field['type'] === 'secret')
                                <input type="password" id="{{ $id }}" name="{{ $key }}" autocomplete="new-password"
                                       class="form-control @if($bag->has($key)) is-invalid @endif"
                                       placeholder="{{ $field['has_web_secret'] ? 'Tersimpan di web — isi untuk mengganti' : 'Kosong = .env ('.$envText.')' }}"
                                       aria-describedby="{{ $id }}-info">
                                @if($field['has_web_secret'])
                                    <div class="form-check mt-1">
                                        <input class="form-check-input" type="checkbox" id="{{ $id }}-clear" name="clear[{{ $key }}]" value="1">
                                        <label class="form-check-label small" for="{{ $id }}-clear">Hapus dari web (kembali ke .env)</label>
                                    </div>
                                @endif
                            @elseif($field['type'] === 'bool' || $field['type'] === 'select')
                                @php($options = $field['type'] === 'bool' ? ['1' => 'Ya', '0' => 'Tidak'] : $field['options'])
                                <select id="{{ $id }}" name="{{ $key }}" class="form-select @if($bag->has($key)) is-invalid @endif" aria-describedby="{{ $id }}-info">
                                    <option value="">Ikuti .env ({{ $envText }})</option>
                                    @foreach($options as $optionValue => $optionLabel)
                                        <option value="{{ $optionValue }}" @selected((string) $value === (string) $optionValue)>{{ $optionLabel }}</option>
                                    @endforeach
                                </select>
                            @else
                                <input type="{{ $field['type'] === 'int' ? 'number' : ($field['type'] === 'url' ? 'url' : 'text') }}"
                                       id="{{ $id }}" name="{{ $key }}" value="{{ $value }}"
                                       @if($field['type'] === 'int') min="{{ $field['min'] }}" max="{{ $field['max'] }}" @endif
                                       class="form-control @if($bag->has($key)) is-invalid @endif"
                                       placeholder="Kosong = .env ({{ $envText }})" aria-describedby="{{ $id }}-info">
                            @endif

                            <div id="{{ $id }}-info" class="form-text">
                                @if($field['help']){{ $field['help'] }}<br>@endif
                                Berlaku: <strong>{{ $field['effective_display'] ?? '(kosong)' }}</strong>
                                · sumber {{ $field['source'] === 'web' ? 'web' : '.env' }} <code class="small">{{ $field['env_name'] }}</code>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="d-flex flex-wrap gap-2 mt-4">
                    <button type="submit" class="btn btn-primary">
                        <i class="bx bx-save me-1" aria-hidden="true"></i>Simpan
                    </button>
                    <button type="submit" class="btn btn-outline-secondary" formaction="{{ route('system.integrations.test', $service) }}">
                        <i class="bx bx-plug me-1" aria-hidden="true"></i>Tes koneksi
                    </button>
                </div>
            </form>

            @if($connection['uses_web'])
                <form method="POST" action="{{ route('system.integrations.reset', $service) }}" class="mt-3"
                      onsubmit="return confirm('Hapus semua pengaturan web {{ $connection['label'] }} dan kembali memakai .env?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-link text-danger p-0 small">Kembalikan semua ke .env</button>
                    @if($connection['updated_at'])<span class="small text-muted ms-2">Terakhir diubah {{ \Illuminate\Support\Carbon::parse($connection['updated_at'])->format('d/m/Y H:i') }}</span>@endif
                </form>
            @endif
        </div>
    </div>
@endforeach

@endsection
