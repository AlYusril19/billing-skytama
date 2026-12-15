{{--
    Bungkus foto/nama user agar bisa diklik → popup profil rekan (layouts/partials/profil-rekan).
    <x-profil-rekan :user="$comment->user"><x-user-avatar :user="$comment->user" /></x-profil-rekan>
    Data kerja saja (nama, foto, role, status, email, no HP); alamat, tanggal lahir & ID Telegram tidak dikirim.
    User null (akun dihapus) → isi ditampilkan tanpa tombol.
--}}
@props(['user'])

@if($user)
    @php
        $roles = $user->billingRoleNames();
        $profil = [
            'name' => $user->name,
            'initials' => $user->initials(),
            'photo' => $user->photoUrl(),
            'role' => $roles ? implode(', ', $roles) : ($user->role ? ucfirst($user->role).' (Gudang)' : null),
            'status' => $user->status,
            'email' => $user->email,
            'nohp' => $user->nohp,
        ];
    @endphp
    <button type="button" {{ $attributes->merge(['class' => 'profil-rekan-btn']) }} data-profil-rekan="{{ json_encode($profil) }}"
            title="Lihat profil {{ $user->name }}" aria-label="Lihat profil {{ $user->name }}">{{ $slot }}</button>
@else
    {{ $slot }}
@endif
