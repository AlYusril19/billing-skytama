{{--
    Nama pelanggan + nama alias (nama yang dikenal di lapangan).
    <x-customer-name :customer="$customer" />                       → Siti Aisyah (Ica)
    <x-customer-name :customer="$billing->customer" :name="$billing->customer_name" />  → nama snapshot tagihan
    <x-customer-name :customer="$c" field />                         → Ica, di bawahnya "KTP: Siti Aisyah"
--}}
@props([
    'customer' => null,
    'name' => null,
    'field' => false,
])

@php
    $ktp = $name ?? $customer?->name ?? '-';
    $alias = $customer?->alias;
    $alias = $alias && mb_strtolower(trim($alias)) !== mb_strtolower(trim($ktp)) ? $alias : null;
@endphp

@if($field && $alias)
    <span {{ $attributes }}>{{ $alias }}<small class="d-block text-muted fw-normal">KTP: {{ $ktp }}</small></span>
@else
    <span {{ $attributes }}>{{ $ktp }}@if($alias) <span class="text-muted fw-normal small">({{ $alias }})</span>@endif</span>
@endif
