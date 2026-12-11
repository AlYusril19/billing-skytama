@extends('layouts.app')

@section('title', 'Cashback Mitra')

@php($shareColors = ['pending' => 'warning', 'paid' => 'success', 'cancelled' => 'secondary'])

@section('content')

<x-page-header title="Cashback (revenue share)" subtitle="Cashback = invoice 1 − invoice 2, dibuat saat invoice lunas dan dicairkan SKYTAMA sesuai tanggal cair." />

<x-card>
    <x-table>
        <caption class="visually-hidden">Cashback mitra</caption>
        <thead><tr><th scope="col">Dokumen</th><th scope="col">Dari invoice</th><th scope="col" class="text-end">Cashback</th><th scope="col">Tanggal cair</th><th scope="col">Status</th></tr></thead>
        <tbody>
            @forelse($shares as $share)
                <tr>
                    <td>{{ $share->number }}</td>
                    <td>{{ $share->invoice_number }}</td>
                    <td class="text-end">@rupiah($share->amount)</td>
                    <td>{{ $share->payout_date->format('d/m/Y') }}@if($share->paid_at)<small class="d-block text-muted">dicairkan {{ $share->paid_at->format('d/m/Y') }}</small>@endif</td>
                    <td><span class="badge bg-label-{{ $shareColors[$share->status] ?? 'secondary' }}">{{ $share->statusLabel() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="5"><x-empty text="Belum ada cashback." /></td></tr>
            @endforelse
        </tbody>
    </x-table>
    <div class="mt-3">{{ $shares->links() }}</div>
</x-card>

@endsection
