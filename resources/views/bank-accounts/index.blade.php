@extends('layouts.app')

@section('title', 'Rekening Perusahaan')

@section('content')

<x-page-header title="Rekening Perusahaan" subtitle="Rekening tujuan transfer pelanggan — dipilih saat mencatat pembayaran transfer & dipakai mencocokkan mutasi bank">
    <x-slot:actions>
        <a href="{{ route('bank-accounts.create') }}" class="btn btn-primary">
            <i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah Rekening
        </a>
    </x-slot:actions>
</x-page-header>

@if($accounts->where('is_active', true)->isEmpty())
    <div class="alert alert-warning" role="status">
        Belum ada rekening aktif. Selama kosong, pembayaran transfer bisa dicatat tanpa rekening tujuan;
        setelah ada rekening aktif, rekening tujuan <strong>wajib</strong> dipilih untuk setiap transfer baru.
    </div>
@endif

<x-table>
    <caption class="visually-hidden">Daftar rekening perusahaan</caption>
    <thead>
        <tr>
            <th scope="col">Bank</th>
            <th scope="col">No. rekening</th>
            <th scope="col">Atas nama</th>
            <th scope="col">Status</th>
            <th scope="col" class="text-end">Pembayaran</th>
            <th scope="col" class="text-end">Aksi</th>
        </tr>
    </thead>
    <tbody>
        @forelse($accounts as $account)
            <tr>
                <td>
                    <span class="fw-semibold">{{ $account->bankLabel() }}</span>
                    @if($account->label)<small class="text-muted d-block">{{ $account->label }}</small>@endif
                </td>
                <td class="font-monospace">{{ $account->account_number }}</td>
                <td>{{ $account->account_name }}</td>
                <td>
                    <span class="badge bg-label-{{ $account->is_active ? 'success' : 'secondary' }}">{{ $account->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                </td>
                <td class="text-end small">
                    {{ number_format($account->payments_count, 0, ',', '.') }} transaksi
                    <span class="d-block text-muted">@rupiah($account->payments_sum_amount ?? 0)</span>
                    @if($account->deposits_count)<span class="d-block text-muted">+ {{ $account->deposits_count }} deposit</span>@endif
                </td>
                <td>
                    <x-button.action class="justify-content-end" aria-label="Aksi untuk rekening {{ $account->account_number }}">
                        <x-button.icon :href="route('payments.report', ['destination_account_id' => $account->id])" icon="bx-list-ul" label="Lihat pembayaran ke rekening {{ $account->account_number }}" />
                        <x-button.icon :href="route('bank-accounts.edit', $account)" icon="bx-edit" label="Ubah rekening {{ $account->account_number }}" variant="warning" />
                        @if(! $account->payments_count && ! $account->deposits_count)
                            <form action="{{ route('bank-accounts.destroy', $account) }}" method="POST" class="d-inline"
                                  onsubmit="return confirm('Hapus rekening {{ addslashes($account->bankLabel().' '.$account->account_number) }}?')">
                                @csrf
                                @method('DELETE')
                                <x-button.icon type="submit" icon="bx-trash" label="Hapus rekening {{ $account->account_number }}" variant="danger" />
                            </form>
                        @endif
                    </x-button.action>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6"><x-empty text="Belum ada rekening perusahaan." /></td>
            </tr>
        @endforelse
    </tbody>
</x-table>

<p class="small text-muted mt-3 mb-0">
    Rekening yang sudah dipakai di pembayaran tidak bisa dihapus dan bank/nomornya tidak bisa diubah (riwayat pencocokan mutasi tetap utuh) —
    nonaktifkan bila tidak dipakai lagi.
</p>

@endsection
