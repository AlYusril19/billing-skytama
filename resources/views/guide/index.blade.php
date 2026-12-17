@extends('layouts.app')

@section('title', 'Panduan Pengguna')

@include('guide.partials.assets')

@section('content')

<x-page-header title="Panduan Pengguna" subtitle="Cara memakai Skytama Billing, disesuaikan dengan tugas Anda." />

<x-guide.search :topics="$topics" large />

<div class="alert alert-primary d-flex gap-3 align-items-start" role="note">
    <i class="bx bx-info-circle fs-3" aria-hidden="true"></i>
    <div>
        <strong>Halo, {{ auth()->user()->name }}!</strong>
        Di bawah ini hanya panduan yang sesuai hak akses Anda
        @if($roles) (peran: {{ implode(', ', $roles) }})@endif.
        Belum tahu mulai dari mana? Baca <a href="{{ route('guide.show', 'mulai') }}">Mulai di sini</a> dulu, cukup 5 menit.
    </div>
</div>

<div class="row g-3">
    @foreach($guides as $key => $guide)
        <div class="col-md-6 col-xl-4">
            <a href="{{ route('guide.show', $key) }}" class="card h-100 text-body text-decoration-none guide-card">
                <div class="card-body d-flex gap-3">
                    <span class="avatar flex-shrink-0">
                        <span class="avatar-initial rounded bg-label-primary"><i class="bx {{ $guide['icon'] }}" aria-hidden="true"></i></span>
                    </span>
                    <div>
                        <h2 class="h6 mb-1">{{ $guide['title'] }}</h2>
                        <p class="small text-muted mb-0">{{ $guide['audience'] }}</p>
                    </div>
                </div>
            </a>
        </div>
    @endforeach
</div>

@endsection
