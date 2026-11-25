@extends('layouts.app')

@section('title', 'Profil Saya')

@section('content')

<x-page-header title="Profil Saya" subtitle="Data profil dikelola di aplikasi Gudang dan diperbarui otomatis setiap login." />

<div class="row g-4">
    <div class="col-lg-5">
        <x-card>
            <div class="text-center">
                <x-user-avatar :user="$user" size="xl" class="mx-auto mb-3" />
                <h2 class="h5 mb-1">{{ $user->name }}</h2>
                <p class="text-muted mb-2">{{ $user->email }}</p>
                <div class="d-flex flex-wrap justify-content-center gap-1">
                    @forelse($user->billingRoleNames() as $role)
                        <span class="badge bg-label-primary text-capitalize">{{ $role }}</span>
                    @empty
                        <span class="badge bg-label-warning">Belum ada akses Billing</span>
                    @endforelse
                </div>
            </div>

            <hr>

            <dl class="row mb-0 small">
                <dt class="col-5 fw-normal text-muted">No. HP</dt>
                <dd class="col-7">{{ $user->nohp ?: '-' }}</dd>
                <dt class="col-5 fw-normal text-muted">Role Gudang</dt>
                <dd class="col-7 text-capitalize">{{ $user->role ?: '-' }}</dd>
                <dt class="col-5 fw-normal text-muted">Status</dt>
                <dd class="col-7 text-capitalize">{{ $user->status ?: '-' }}</dd>
                <dt class="col-5 fw-normal text-muted">Sinkron terakhir</dt>
                <dd class="col-7 mb-0">{{ $user->last_sync_at ? \Illuminate\Support\Carbon::parse($user->last_sync_at)->translatedFormat('d F Y, H:i') : '-' }}</dd>
            </dl>

            @unless($user->photoUrl())
                <p class="small text-muted mt-3 mb-0">
                    <i class="bx bx-info-circle me-1" aria-hidden="true"></i>Foto profil belum ada. Unggah foto di aplikasi Gudang;
                    foto akan tampil di sini setelah login berikutnya.
                </p>
            @endunless
        </x-card>
    </div>

    <div class="col-lg-7">
        <x-card title="Ganti Password" subtitle="Password tersimpan di Gudang: password baru berlaku untuk Billing dan Gudang.">
            @if(session('status') === 'password-updated')
                <div class="alert alert-success" role="status">Password berhasil diganti.</div>
            @endif

            <form method="POST" action="{{ route('password.update') }}" novalidate>
                @csrf
                @method('PUT')

                @foreach([
                    'current_password' => ['Password saat ini', 'current-password'],
                    'password' => ['Password baru', 'new-password'],
                    'password_confirmation' => ['Ulangi password baru', 'new-password'],
                ] as $field => [$label, $autocomplete])
                    @php($error = $errors->updatePassword->first($field))
                    <div class="mb-3">
                        <label for="update_password_{{ $field }}" class="form-label">{{ $label }} <span class="text-danger" aria-hidden="true">*</span></label>
                        <input id="update_password_{{ $field }}" type="password" name="{{ $field }}" autocomplete="{{ $autocomplete }}"
                               class="form-control {{ $error ? 'is-invalid' : '' }}" required aria-required="true"
                               @if($error) aria-invalid="true" aria-describedby="update_password_{{ $field }}-error" @endif>
                        @if($error)
                            <div id="update_password_{{ $field }}-error" class="invalid-feedback">{{ $error }}</div>
                        @endif
                    </div>
                @endforeach

                <p class="small text-muted">Minimal 8 karakter dan berbeda dari password lama.</p>

                <div class="text-end">
                    <x-button.save>Simpan Password</x-button.save>
                </div>
            </form>
        </x-card>
    </div>
</div>

@endsection
