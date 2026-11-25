{{--
    Avatar user: foto profil dari Gudang, otomatis jatuh ke inisial bila
    foto kosong atau gagal dimuat.
    <x-user-avatar :user="$user" />            (ukuran standar)
    <x-user-avatar :user="$user" size="xl" />  (sm | md | lg | xl)
--}}
@props([
    'user',
    'size' => null,
    'online' => false,
])

@php
    $photo = $user?->photoUrl();
    $initials = $user?->initials() ?? '?';
    $sizeClass = $size ? 'avatar-'.$size : '';
@endphp

<span {{ $attributes->merge(['class' => trim("avatar {$sizeClass} ".($online ? 'avatar-online' : ''))]) }}>
    @if($photo)
        <img src="{{ $photo }}" alt="Foto {{ $user->name }}" class="rounded-circle" style="object-fit: cover;"
             loading="lazy" referrerpolicy="no-referrer"
             onerror="this.replaceWith(Object.assign(document.createElement('span'), {className: 'avatar-initial rounded-circle bg-label-primary', textContent: '{{ $initials }}'}))">
    @else
        <span class="avatar-initial rounded-circle bg-label-primary" aria-hidden="true">{{ $initials }}</span>
    @endif
</span>
