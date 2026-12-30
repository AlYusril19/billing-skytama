{{-- Header & navigasi tab halaman tagihan per pelanggan. Variabel: $customer, $title, $active --}}
<x-page-header :title="$title" subtitle="{{ $customer->displayName() }} · {{ $customer->customer_code }}{{ $customer->trashed() ? ' · diarsipkan' : '' }}">
    <x-slot:actions>
        @unless($customer->trashed())
            <x-button.back-to-customers />
            <a href="{{ route('customers.show', $customer) }}" class="btn btn-outline-secondary">
                <i class="bx bx-user me-1" aria-hidden="true"></i>Detail Pelanggan
            </a>
            @canany(['billings.manual-request', 'billings.manual-approve'])
                @if(app(\App\Services\Billing\ManualBillingWindow::class)->closedReason() === null)
                    <a href="{{ route('manual-billings.customer', $customer) }}" class="btn btn-outline-secondary">
                        <i class="bx bx-edit me-1" aria-hidden="true"></i>Tagihan Manual
                    </a>
                @endif
            @endcanany
        @else
            @can('customers.archive')
            <a href="{{ route('customers.archived') }}" class="btn btn-outline-secondary">
                <i class="bx bx-archive me-1" aria-hidden="true"></i>Arsip Customer
            </a>
            @endcan
        @endunless
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()">
            <i class="bx bx-printer me-1" aria-hidden="true"></i>Cetak
        </button>
    </x-slot:actions>
</x-page-header>

@include('payments._receipt-alert')

@if($customer->trashed())
    <div class="alert alert-secondary" role="note">
        Pelanggan ini <strong>diarsipkan</strong> sejak {{ $customer->deleted_at->format('d/m/Y') }}. Histori tagihan tetap dapat dilihat.
    </div>
@endif

<ul class="nav nav-pills mb-4 d-print-none">
    <li class="nav-item">
        <a class="nav-link {{ $active === 'history' ? 'active' : '' }}" @if($active === 'history') aria-current="page" @endif
           href="{{ route('customers.billing-history', $customer) }}">Riwayat Tagihan</a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ $active === 'outstanding' ? 'active' : '' }}" @if($active === 'outstanding') aria-current="page" @endif
           href="{{ route('customers.outstanding', $customer) }}">Belum Lunas</a>
    </li>
</ul>
