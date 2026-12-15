@extends('layouts.app')

@section('title', 'Profil Saya')

{{--
  Profil Saya. Tata letak sama dengan profil web Teknisi & Gudang: kartu foto + identitas, tab
  (?menu=account|notification|security), lalu isi tab. Klik foto = popup foto besar.
  Semua data tersimpan di Gudang (lihat ProfileController).
--}}
@section('content')
@php
    $photo = $user->photoUrl();
    $tab = fn (string $code) => route('profile.edit', ['menu' => $code]);
    $statusMessages = [
        'profile-updated' => 'Profil berhasil disimpan.',
        'photo-updated' => 'Foto profil berhasil diganti.',
        'password-updated' => 'Password berhasil diganti.',
    ];
    // error validasi biasa (bukan ganti password, yang tampil di form-nya sendiri)
    $profileErrors = $errors->getBag('default');
@endphp

@if(isset($statusMessages[session('status')]))
    <div class="alert alert-success alert-dismissible py-2" role="status">
        {{ $statusMessages[session('status')] }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
@endif
@if(session('error'))
    <div class="alert alert-danger alert-dismissible py-2" role="alert">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
@endif
@if($profileErrors->any())
    <div class="alert alert-danger py-2" role="alert">
        <ul class="mb-0 ps-3">
            @foreach($profileErrors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="card mb-4">
    <div class="card-body d-flex flex-column flex-sm-row align-items-center gap-4">
        <button type="button" class="profil-foto-tombol" data-bs-toggle="modal" data-bs-target="#modalFotoProfil" title="Lihat foto profil" aria-label="Lihat foto profil">
            @if($photo)
                <img src="{{ $photo }}" alt="Foto profil" class="d-block rounded" height="100" width="100" id="preview-foto" referrerpolicy="no-referrer">
            @else
                <span class="profil-foto-inisial rounded bg-label-primary" id="preview-foto-inisial">{{ $user->initials() }}</span>
            @endif
            <span class="profil-foto-zoom"><i class="bx bx-zoom-in" aria-hidden="true"></i></span>
        </button>
        <div class="flex-grow-1 text-center text-sm-start">
            <h5 class="mb-1">{{ $user->name }}</h5>
            <div class="text-muted small mb-2">{{ $user->email }}</div>
            <div class="d-flex flex-wrap justify-content-center justify-content-sm-start gap-1">
                @forelse($user->billingRoleNames() as $role)
                    <span class="badge bg-label-primary text-capitalize">{{ $role }}</span>
                @empty
                    <span class="badge bg-label-warning">Belum ada akses Billing</span>
                @endforelse
                <span class="badge bg-label-{{ strtolower((string) $user->status) === 'aktif' ? 'success' : 'secondary' }} text-capitalize">{{ $user->status ?: '-' }}</span>
            </div>
        </div>
        <div class="text-center text-sm-end">
            <form method="POST" action="{{ route('profile.photo') }}" enctype="multipart/form-data" id="form-foto" class="d-inline">
                @csrf
                <label for="photo" class="btn btn-primary mb-1" tabindex="0">
                    <i class="bx bx-upload me-1" aria-hidden="true"></i> Ganti foto
                    <input type="file" id="photo" name="photo" accept="image/*" hidden>
                </label>
            </form>
            <div class="small text-muted">JPG, PNG, WebP atau GIF, ukuran berapa pun:<br class="d-none d-sm-inline"> foto otomatis dipotong &amp; dikompres.</div>
        </div>
    </div>
</div>

<ul class="nav nav-pills flex-column flex-md-row mb-3">
    <li class="nav-item">
        <a class="nav-link {{ $menu === 'account' ? 'active' : '' }}" href="{{ $tab('account') }}"><i class="bx bx-user me-1" aria-hidden="true"></i> Akun</a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ $menu === 'notification' ? 'active' : '' }}" href="{{ $tab('notification') }}">
            <i class="bx bx-bell me-1" aria-hidden="true"></i> Notifikasi
            @if(blank($user->id_telegram))
                <span class="badge bg-primary ms-2">New</span>
            @endif
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ $menu === 'security' ? 'active' : '' }}" href="{{ $tab('security') }}"><i class="bx bx-lock-alt me-1" aria-hidden="true"></i> Keamanan</a>
    </li>
</ul>

@if($menu === 'account')
    <div class="card">
        <h5 class="card-header">Data akun</h5>
        <div class="card-body">
            <form method="POST" action="{{ route('profile.update') }}">
                @csrf
                @method('PUT')
                <div class="row g-3">
                    <div class="mb-3 col-md-6">
                        <label class="form-label" for="name">Nama</label>
                        <input type="text" class="form-control" id="name" name="name" maxlength="64" value="{{ old('name', $user->name) }}" required>
                    </div>
                    <div class="mb-3 col-md-6">
                        <label class="form-label" for="email">Email</label>
                        <input type="email" class="form-control" id="email" value="{{ $user->email }}" readonly>
                        <div class="form-text">Email dipakai login di semua web dan hanya bisa diubah di Gudang.</div>
                    </div>
                    <div class="mb-3 col-md-6">
                        <label class="form-label" for="nohp">No HP</label>
                        <input type="tel" inputmode="numeric" class="form-control" id="nohp" name="nohp" maxlength="13" value="{{ old('nohp', $user->nohp) }}" placeholder="085712345678">
                    </div>
                    <div class="mb-3 col-md-6">
                        <label class="form-label" for="alamat">Alamat</label>
                        <input type="text" class="form-control" id="alamat" name="alamat" maxlength="255" value="{{ old('alamat', $user->alamat) }}" placeholder="RT.05 RW.02 Ds. Kalikatir Kec. Gondang Mojokerto">
                    </div>
                    <div class="mb-3 col-md-6">
                        <label class="form-label" for="tanggal_lahir">Tanggal Lahir</label>
                        <input type="date" class="form-control" id="tanggal_lahir" name="tanggal_lahir" value="{{ old('tanggal_lahir', optional($user->tanggal_lahir ? \Illuminate\Support\Carbon::parse($user->tanggal_lahir) : null)->format('Y-m-d')) }}">
                    </div>
                    <div class="mb-3 col-md-6">
                        <span class="form-label d-block">Role Gudang / sinkron terakhir</span>
                        <span class="badge bg-label-secondary text-capitalize">{{ $user->role ?: '-' }}</span>
                        <span class="small text-muted ms-1">{{ $user->last_sync_at ? \Illuminate\Support\Carbon::parse($user->last_sync_at)->translatedFormat('d F Y, H:i') : '-' }}</span>
                        <div class="form-text">Role Billing diatur admin di menu Akses User.</div>
                    </div>
                </div>
                <div class="mt-4">
                    <button type="submit" class="btn btn-primary me-2">Simpan</button>
                    <button type="reset" class="btn btn-outline-secondary">Batal</button>
                </div>
            </form>
        </div>
    </div>
@elseif($menu === 'notification')
    <div class="card">
        <h5 class="card-header">Notifikasi Telegram</h5>
        <div class="card-body">
            <form method="POST" action="{{ route('profile.update') }}">
                @csrf
                @method('PUT')
                <div class="row g-3">
                    <div class="mb-3 col-md-6">
                        <label class="form-label" for="id_telegram">ID Telegram</label>
                        <input type="text" inputmode="numeric" class="form-control" id="id_telegram" name="id_telegram" maxlength="15" value="{{ old('id_telegram', $user->id_telegram) }}" placeholder="1234567890">
                        <div class="form-text">Chat ID angka untuk notifikasi bot (bukan username). ID akun bisa dilihat lewat bot <b>@userinfobot</b>.</div>
                    </div>
                </div>
                <div class="mt-4">
                    <button type="submit" class="btn btn-primary me-2">Simpan</button>
                    <button type="reset" class="btn btn-outline-secondary">Batal</button>
                </div>
            </form>
        </div>
    </div>
@else
    <div class="card">
        <h5 class="card-header">Ganti Password</h5>
        <div class="card-body">
            <p class="small text-muted">Password tersimpan di Gudang: password baru berlaku untuk Billing, Gudang, dan Teknisi.</p>
            <form method="POST" action="{{ route('password.update') }}" novalidate>
                @csrf
                @method('PUT')
                <div class="row g-3">
                    @foreach([
                        'current_password' => ['Password saat ini', 'current-password'],
                        'password' => ['Password baru', 'new-password'],
                        'password_confirmation' => ['Ulangi password baru', 'new-password'],
                    ] as $field => [$label, $autocomplete])
                        @php($error = $errors->updatePassword->first($field))
                        <div class="mb-3 col-md-6">
                            <label for="update_password_{{ $field }}" class="form-label">{{ $label }} <span class="text-danger" aria-hidden="true">*</span></label>
                            <input id="update_password_{{ $field }}" type="password" name="{{ $field }}" autocomplete="{{ $autocomplete }}"
                                   class="form-control {{ $error ? 'is-invalid' : '' }}" required aria-required="true"
                                   @if($error) aria-invalid="true" aria-describedby="update_password_{{ $field }}-error" @endif>
                            @if($error)
                                <div id="update_password_{{ $field }}-error" class="invalid-feedback">{{ $error }}</div>
                            @endif
                        </div>
                        @if($field === 'current_password')
                            <div class="w-100 m-0"></div>
                        @endif
                    @endforeach
                </div>
                <p class="small text-muted">Minimal 8 karakter dan berbeda dari password lama.</p>
                <div class="mt-2">
                    <x-button.save>Simpan Password</x-button.save>
                </div>
            </form>
        </div>
    </div>
@endif

{{-- Popup foto profil --}}
<div class="modal fade" id="modalFotoProfil" tabindex="-1" aria-labelledby="judulFotoProfil" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="judulFotoProfil">{{ $user->name }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body text-center">
                @if($photo)
                    <img src="{{ $photo }}" alt="Foto profil {{ $user->name }}" class="img-fluid rounded profil-foto-besar" referrerpolicy="no-referrer">
                @else
                    <span class="profil-foto-inisial profil-foto-inisial-besar rounded bg-label-primary mx-auto">{{ $user->initials() }}</span>
                    <p class="small text-muted mt-3 mb-0">Foto profil belum ada. Klik <b>Ganti foto</b> untuk mengunggah.</p>
                @endif
            </div>
            <div class="modal-footer">
                <label for="photo" class="btn btn-primary mb-0" data-bs-dismiss="modal"><i class="bx bx-upload me-1" aria-hidden="true"></i> Ganti foto</label>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<style>
    .profil-foto-tombol { position: relative; padding: 0; border: 0; background: none; border-radius: .5rem; cursor: zoom-in; }
    .profil-foto-tombol img { object-fit: cover; }
    .profil-foto-inisial { display: flex; align-items: center; justify-content: center; width: 100px; height: 100px; font-size: 2rem; font-weight: 600; }
    .profil-foto-inisial-besar { width: 200px; height: 200px; font-size: 4rem; }
    .profil-foto-zoom { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; border-radius: .5rem;
        background: rgba(0, 0, 0, .35); color: #fff; font-size: 1.75rem; opacity: 0; transition: opacity .15s; }
    .profil-foto-tombol:hover .profil-foto-zoom, .profil-foto-tombol:focus-visible .profil-foto-zoom { opacity: 1; }
    .profil-foto-besar { max-height: 70vh; object-fit: contain; }
</style>
@endsection

@push('scripts')
<script>
    // foto dipilih → langsung diunggah (dipotong & dikompres di server sebelum dikirim ke Gudang)
    document.getElementById('photo')?.addEventListener('change', function (e) {
        if (e.target.files && e.target.files[0]) document.getElementById('form-foto').submit();
    });
</script>
@endpush
