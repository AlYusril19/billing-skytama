@extends('layouts.app')

@section('title', 'Tindakan Jaringan')

@section('content')

<x-page-header title="Tindakan Jaringan"
               subtitle="Suspend / restore PPPoE. Status layanan baru berubah setelah perubahan di router terverifikasi.">
    <x-slot:actions>
        <x-live-indicator interval="10" />
    </x-slot:actions>
</x-page-header>

<div data-live-region="pending">
@if($pendingCount > 0 && ! request('status'))
    <div class="alert alert-warning" role="status">
        {{ $pendingCount }} tindakan menunggu persetujuan.
        <a href="{{ route('network.actions.index', ['status' => 'pending_approval']) }}">Tampilkan</a>
    </div>
@endif
</div>

<x-filter :action="route('network.actions.index')">
    <x-form.search label="Cari" placeholder="Nama, no. layanan, username PPPoE" col="col-md-4" />
    <div class="col-md-2">
        <label for="filter-status" class="form-label">Status</label>
        <select id="filter-status" name="status" class="form-select">
            <option value="">Semua</option>
            @foreach(\App\Models\NetworkAction::STATUSES as $value => $label)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2">
        <label for="filter-type" class="form-label">Jenis</label>
        <select id="filter-type" name="type" class="form-select">
            <option value="">Semua</option>
            @foreach(\App\Models\NetworkAction::TYPES as $value => $label)
                <option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2">
        <label for="filter-router" class="form-label">Router</label>
        <select id="filter-router" name="router_id" class="form-select">
            <option value="">Semua</option>
            @foreach($routers as $router)
                <option value="{{ $router->id }}" @selected((string) request('router_id') === (string) $router->id)>{{ $router->name }}</option>
            @endforeach
        </select>
    </div>
</x-filter>

<div data-live-region="table">
<div class="card">
    @include('network.actions._table', ['actions' => $actions])
</div>

<div class="mt-3">
    {{ $actions->links() }}
</div>
</div>

@endsection
