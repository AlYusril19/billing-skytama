@extends('layouts.app')

@section('title', 'Configuration')

@section('content')

<x-page-header
    title="Configuration"
    subtitle="Konfigurasi aplikasi">
</x-page-header>

<form
    action="{{ route('configurations.update') }}"
    method="POST"
    enctype="multipart/form-data">

    @csrf
    @method('PUT')

    {{-- Company --}}
    <div class="card mb-4">

        <div class="card-header">

            <h5 class="mb-0">
                Company
            </h5>

        </div>

        <div class="card-body">

            @foreach($companyConfigurations as $configuration)

                @if($configuration->key === 'company_logo')

                    <div class="mb-3">

                        <label class="form-label">
                            {{ $configuration->description }}
                        </label>

                        <input
                            type="file"
                            class="form-control @error('configurations.company_logo') is-invalid @enderror"
                            name="configurations[company_logo]"
                            accept=".jpg,.jpeg,.png,.webp">

                        @error('configurations.company_logo')
                            <div class="invalid-feedback">
                                {{ $message }}
                            </div>
                        @enderror

                        @if($configuration->value)

                            <div class="mt-2">

                                <img
                                    src="{{ asset('storage/'.$configuration->value) }}"
                                    alt="Logo"
                                    style="max-height: 70px; max-width: 220px;">

                            </div>

                        @endif

                    </div>

            @endforeach

        </div>

    </div>

    {{-- Billing --}}
    <div class="card mb-4">

        <div class="card-header">

            <h5 class="mb-0">
                Billing
            </h5>

        </div>

        <div class="card-body">

            @foreach($billingConfigurations as $configuration)

                <div class="mb-3">

                    <label class="form-label">

                        {{ $configuration->description }}

                    </label>

                    <input
                        type="{{ $configuration->type == 'integer' ? 'number' : 'text' }}"
                        class="form-control"
                        name="configurations[{{ $configuration->key }}]"
                        value="{{ old('configurations.'.$configuration->key, $configuration->value) }}">

                </div>

            @endforeach

        </div>

    </div>

    {{-- Service --}}
    <div class="card mb-4">

        <div class="card-header">

            <h5 class="mb-0">
                Service
            </h5>

        </div>

        <div class="card-body">

            @foreach($serviceConfigurations as $configuration)

                <div class="mb-3">

                    <label class="form-label">

                        {{ $configuration->description }}

                    </label>

                    <input
                        type="{{ $configuration->type == 'integer' ? 'number' : 'text' }}"
                        class="form-control"
                        name="configurations[{{ $configuration->key }}]"
                        value="{{ old('configurations.'.$configuration->key, $configuration->value) }}">

                </div>

            @endforeach

        </div>

    </div>

    {{-- General --}}
    <div class="card mb-4">

        <div class="card-header">

            <h5 class="mb-0">
                General
            </h5>

        </div>

        <div class="card-body">

            @foreach($generalConfigurations as $configuration)

                <div class="mb-3">

                    <label class="form-label">

                        {{ $configuration->description }}

                    </label>

                    <input
                        type="{{ $configuration->type == 'integer' ? 'number' : 'text' }}"
                        class="form-control"
                        name="configurations[{{ $configuration->key }}]"
                        value="{{ old('configurations.'.$configuration->key, $configuration->value) }}">

                </div>

            @endforeach

        </div>

    </div>

    <div class="text-end">

        <x-button.save />

    </div>

</form>

@endsection