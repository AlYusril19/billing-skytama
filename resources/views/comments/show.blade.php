@extends('layouts.app')

@section('title', 'Diskusi '.ucfirst($label))

@section('content')
<x-page-header :title="'Diskusi '.$label" subtitle="Komentar & evaluasi hanya terlihat oleh user yang berhak melihat data ini.">
    <x-slot:actions>
        @if($objectUrl)
            <a href="{{ $objectUrl }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-link-external me-1" aria-hidden="true"></i>Buka data asli</a>
        @endif
    </x-slot:actions>
</x-page-header>

@if($summary)
    <div class="card">
        <div class="card-body py-3">
            <dl class="row mb-0 small">
                @foreach($summary as $key => $value)
                    <dt class="col-5 col-md-2 text-muted fw-normal">{{ $key }}</dt>
                    <dd class="col-7 col-md-4 mb-1">{{ $value }}</dd>
                @endforeach
            </dl>
        </div>
    </div>
@endif

<x-comments :subject="$subject" />
@endsection
