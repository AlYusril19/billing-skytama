@extends('layouts.portal')

@section('title', 'Profil')

@section('content')

<h1 class="h4 mb-3">Profil</h1>

<div class="card mb-3">
    <div class="card-body">
        <h2 class="h6">Data pelanggan</h2>
        <dl class="row small mb-0">
            <dt class="col-5 fw-normal text-muted">Nama</dt>
            <dd class="col-7 mb-1">{{ $customer->name }}</dd>
            <dt class="col-5 fw-normal text-muted">No. Pelanggan</dt>
            <dd class="col-7 mb-1">{{ $customer->customer_code }}</dd>
            <dt class="col-5 fw-normal text-muted">No. HP</dt>
            <dd class="col-7 mb-1">{{ $customer->phone }}</dd>
            <dt class="col-5 fw-normal text-muted">Email</dt>
            <dd class="col-7 mb-1">{{ $customer->email ?: '-' }}</dd>
            <dt class="col-5 fw-normal text-muted">Alamat pemasangan</dt>
            <dd class="col-7 mb-1">{{ $customer->address ?: '-' }}</dd>
            <dt class="col-5 fw-normal text-muted">Akun portal</dt>
            <dd class="col-7 mb-0">
                Aktif sejak {{ $account->activated_at?->translatedFormat('d M Y') ?? '-' }}
                @if($account->last_login_at)<span class="text-muted d-block">Login terakhir {{ $account->last_login_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</span>@endif
            </dd>
        </dl>
        <p class="small text-muted mt-2 mb-0">Perubahan nama, NIK, atau kepemilikan layanan dilakukan oleh admin.</p>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <h2 class="h6">Email</h2>
        <form action="{{ route('portal.profile.email') }}" method="POST" class="d-flex gap-2 align-items-end" novalidate>
            @csrf @method('PUT')
            <div class="flex-grow-1">
                <x-form.input type="email" name="email" label="Email (langsung tersimpan)" :value="$customer->email" autocomplete="email" />
            </div>
            <button type="submit" class="btn btn-primary mb-3">Simpan</button>
        </form>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <h2 class="h6">Ajukan perubahan No. HP / alamat</h2>
        <p class="small text-muted">Perubahan diterapkan setelah disetujui admin.</p>
        @foreach(['phone', 'address'] as $field)
            @if($errors->change->has($field))<div class="alert alert-danger small" role="alert">{{ $errors->change->first($field) }}</div>@endif
        @endforeach
        <form action="{{ route('portal.profile.change') }}" method="POST" novalidate>
            @csrf
            <x-form.input name="phone" label="No. HP / WhatsApp baru" inputmode="tel" :value="old('phone')" />
            <x-form.textarea name="address" label="Alamat pemasangan baru" rows="2"></x-form.textarea>
            <x-form.input name="reason" label="Keterangan (opsional)" :value="old('reason')" />
            <button type="submit" class="btn btn-outline-primary">Kirim Permintaan</button>
        </form>

        @if($requests->isNotEmpty())
            <h3 class="h6 mt-4">Riwayat permintaan</h3>
            @foreach($requests as $request)
                <div class="py-2 border-bottom small">
                    <div class="d-flex justify-content-between">
                        <span>{{ $request->created_at->format('d/m/Y') }} · {{ implode(', ', array_map(fn ($f) => $fields[$f] ?? $f, array_keys($request->new_values))) }}</span>
                        <span class="badge bg-label-{{ ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'][$request->status] ?? 'secondary' }}">{{ $request->statusLabel() }}</span>
                    </div>
                    @if($request->review_note)<div class="text-muted">Catatan admin: {{ $request->review_note }}</div>@endif
                    @if($request->isPending())
                        <form action="{{ route('portal.profile.change.cancel', $request) }}" method="POST" class="mt-1">
                            @csrf
                            <button type="submit" class="btn btn-link btn-sm p-0 text-danger">Batalkan</button>
                        </form>
                    @endif
                </div>
            @endforeach
        @endif
    </div>
</div>

<div class="card">
    <div class="card-body">
        <h2 class="h6">Ganti password</h2>
        @foreach(['current_password', 'password'] as $field)
            @if($errors->password->has($field))<div class="alert alert-danger small" role="alert">{{ $errors->password->first($field) }}</div>@endif
        @endforeach
        <form action="{{ route('portal.profile.password') }}" method="POST" novalidate>
            @csrf @method('PUT')
            <x-form.input type="password" name="current_password" label="Password sekarang" required autocomplete="current-password" />
            <x-form.input type="password" name="password" label="Password baru" required autocomplete="new-password" help="Minimal 8 karakter, berisi huruf dan angka." />
            <x-form.input type="password" name="password_confirmation" label="Ulangi password baru" required autocomplete="new-password" />
            <button type="submit" class="btn btn-primary">Ganti Password</button>
        </form>
    </div>
</div>

@endsection
