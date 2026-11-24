@extends('layouts.app')

@section('title', 'Edit Layanan')

@section('content')

<x-page-header title="Edit Layanan {{ $customer->name }}">
    <x-slot:actions>
        <x-button.cancel
            :href="route('customers.services.index', $customer)">
            Kembali
        </x-button.cancel>
    </x-slot:actions>
</x-page-header>

<form
    action="{{ route('customers.services.update', [$customer, $service]) }}"
    method="POST">

    @csrf
    @method('PUT')

    @include('customer-services._form')

    <div class="d-flex justify-content-end gap-2 mt-3">
        <x-button.cancel :href="route('customers.services.index', $customer)" />
        <x-button.save />
    </div>

</form>

@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {

    const packageSelect = document.getElementById('service_package_id');
    const monthlyPrice = document.getElementById('monthly_price');
    const installationFee = document.getElementById('installation_fee');

    if (!packageSelect || !monthlyPrice || !installationFee) {
        return;
    }

    packageSelect.addEventListener('change', function () {
        const option = this.options[this.selectedIndex];

        monthlyPrice.value = option.dataset.price || '';
        installationFee.value = option.dataset.installation || 0;
    });

});
</script>
@endpush