@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')

<div class="card">

    <div class="card-body">

        <x-card
            title="Testing UI Kit">

            <x-form.input
                name="name"
                label="Nama Customer"
                required
            />

            <x-form.input
                name="phone"
                label="Nomor HP"
            />

            <x-slot:footer>

                <button
                    class="btn btn-secondary">

                    Batal

                </button>

                <button
                    class="btn btn-primary">

                    Simpan

                </button>

            </x-slot>

        </x-card>

    </div>

</div>

@endsection