@extends('layouts.app')

@section('title', 'Catat Deposit')

@section('content')

<x-page-header title="Catat Deposit" subtitle="Uang pelanggan yang diterima sebelum tagihannya dibuat. Deposit bukan pembayaran tagihan sampai dialokasikan.">
    <x-slot:actions>
        <x-button.cancel :href="$customer ? route('customers.deposits', $customer) : route('deposits.index')">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<form action="{{ route('deposits.store') }}" method="POST" id="deposit-form" enctype="multipart/form-data" novalidate>
    @csrf
    {{-- Cegah deposit ganda bila form terkirim dua kali. --}}
    <input type="hidden" name="form_token" value="{{ old('form_token', (string) \Illuminate\Support\Str::uuid()) }}">

    @if($blocker)
        <div class="alert alert-warning" role="alert">{{ $blocker }}</div>
    @else
        <p class="small text-muted">Deposit hanya dapat dicatat bila customer tidak punya tagihan belum lunas.</p>
    @endif

    <x-card title="Deposit" class="mb-4">
        <div class="row">
            <div class="col-md-6">
                @if($customer)
                    <input type="hidden" name="customer_id" value="{{ $customer->id }}">
                    <p class="mb-1 text-muted small">Customer</p>
                    <p class="fw-semibold">{{ $customer->name }} <span class="text-muted">({{ $customer->customer_code }})</span></p>
                    <p class="small">Saldo saat ini: <strong>@rupiah($balance['total'])</strong></p>
                @else
                    <x-form.select name="customer_id" label="Customer" required>
                        <option value="">-- Pilih --</option>
                        @foreach($customers as $option)
                            <option value="{{ $option->id }}" @selected((string) old('customer_id') === (string) $option->id)>{{ $option->name }} ({{ $option->customer_code }})</option>
                        @endforeach
                    </x-form.select>
                @endif
            </div>
            <div class="col-md-6">
                @if($customer)
                    <x-form.select name="customer_service_id" label="Khusus layanan" :placeholder="null"
                                   help="Pilih layanan agar saldo tidak terpakai untuk layanan lain.">
                        <option value="">Semua layanan customer ini</option>
                        @foreach($customer->services as $service)
                            <option value="{{ $service->id }}" @selected((string) old('customer_service_id') === (string) $service->id)>{{ $service->service_number }} · {{ $service->package?->name }}</option>
                        @endforeach
                    </x-form.select>
                @endif
            </div>
            <div class="col-md-6">
                <x-form.input type="number" name="amount" label="Nominal (Rp)" required min="1" step="1" :value="old('amount')" inputmode="numeric" />
            </div>
            <div class="col-md-6">
                <x-form.input type="date" name="received_date" label="Tanggal Diterima" required :value="old('received_date', now()->toDateString())" :max="now()->toDateString()" />
            </div>
            <div class="col-md-6">
                <x-form.select name="payment_method" label="Metode" :options="\App\Models\Payment::METHODS" :selected="old('payment_method', 'cash')" :placeholder="null" required />
            </div>
            <div class="col-md-6">
                <x-form.input name="reference_number" label="No. Referensi" :value="old('reference_number')" placeholder="No. transfer / bukti (opsional)" />
            </div>
            <div class="col-12">
                @include('payments._destination-account', ['form' => 'deposit-form'])
            </div>
            <div class="col-md-6">
                @include('finance._cash-account', ['form' => 'deposit-form'])
            </div>
            <div class="col-12">
                @include('finance._proof', ['id' => 'deposit-proof'])
            </div>
            <div class="col-12">
                <x-form.textarea name="notes" label="Catatan" rows="2">{{ old('notes') }}</x-form.textarea>
            </div>

        </div>

        <x-slot:footer>
            <div class="d-flex justify-content-end gap-2">
                <x-button.cancel :href="$customer ? route('customers.deposits', $customer) : route('deposits.index')" />
                <x-button.save :disabled="(bool) $blocker">Simpan Deposit</x-button.save>
            </div>
        </x-slot:footer>
    </x-card>
</form>

@endsection
