@extends('layouts.app')

@section('title', 'Atur Role User')

@section('content')

<x-page-header title="Atur Role: {{ $user->name }}" subtitle="{{ $user->email }} · role Gudang: {{ $user->role ?: '-' }}" />

@if($user->isSuperAdmin() && ! $user->hasRole('superadmin'))
    <div class="alert alert-info" role="note">
        User ini berstatus <strong>superadmin di Gudang</strong>, sehingga otomatis memiliki semua akses Billing
        walaupun tanpa role di bawah ini.
    </div>
@endif

<div class="card">
    <div class="card-body">
        @if($isSelf)
            <p class="mb-0">Anda tidak dapat mengubah role akun sendiri.</p>
        @else
            <form action="{{ route('users.roles.update', $user) }}" method="POST">
                @csrf
                @method('PUT')

                <fieldset>
                    <legend class="h6">Role Billing</legend>
                    <p class="small text-muted">Boleh lebih dari satu; hak akses digabung. Tanpa role, user hanya melihat halaman "Belum ada akses".</p>

                    @error('roles.*')<div class="text-danger small mb-2">{{ $message }}</div>@enderror

                    @php($current = old('roles', $user->roles->pluck('name')->all()))
                    @foreach($roles as $role)
                        @php($locked = $role->name === 'superadmin' && ! auth()->user()->isSuperAdmin())
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" name="roles[]" value="{{ $role->name }}"
                                   id="role-{{ $role->id }}" @checked(in_array($role->name, $current, true)) @disabled($locked)>
                            <label class="form-check-label" for="role-{{ $role->id }}">
                                <span class="text-capitalize fw-semibold">{{ $role->name }}</span>
                                <small class="text-muted">
                                    · {{ $role->name === 'superadmin' ? 'semua akses' : $role->permissions_count.' permission' }}
                                    @if($locked) · hanya superadmin yang dapat mengatur @endif
                                </small>
                            </label>
                            @if($locked && in_array($role->name, $current, true))
                                <input type="hidden" name="roles[]" value="{{ $role->name }}">
                            @endif
                        </div>
                    @endforeach
                </fieldset>

                <div class="d-flex justify-content-end gap-2 mt-3">
                    <x-button.cancel :href="route('users.index')" />
                    <x-button.save />
                </div>
            </form>
        @endif
    </div>
</div>

@endsection
