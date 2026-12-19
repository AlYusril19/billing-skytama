@extends('layouts.app')

@section('title', 'Pembayaran Online')

@section('content')

<x-page-header title="Pembayaran Online" subtitle="Transaksi pelanggan lewat Duitku (VA, QRIS, e-wallet, retail). Pembayaran sukses tercatat otomatis ke tagihan.">
    <x-slot:actions>
        <x-live-indicator interval="15" />
    </x-slot:actions>
</x-page-header>

@if(! $enabled)
    <div class="alert alert-warning" role="alert">
        Pembayaran online belum aktif. Isi <code>DUITKU_ENABLED</code>, <code>DUITKU_MERCHANT_CODE</code>, dan
        <code>DUITKU_API_KEY</code> di <code>.env</code> (lihat <code>docs/OPERATIONS.md</code>).
    </div>
@elseif($testModeInProduction)
    <div class="alert alert-danger" role="alert">
        <strong>Duitku masih mode sandbox di server production.</strong> Link bayar online disembunyikan dari pelanggan
        (pesan WhatsApp, portal, halaman bayar), dan transaksi uji tidak melunasi tagihan. Staf yang login tetap bisa mencoba.
        Setelah akun Duitku disetujui: <code>DUITKU_SANDBOX=false</code>, isi kredensial produksi, lalu <code>php artisan config:cache</code>.
    </div>
@elseif($sandbox)
    <div class="alert alert-info" role="note">
        Mode <strong>sandbox</strong> (uji coba Duitku): transaksi tidak memakai uang sungguhan.
    </div>
@endif

<p class="small text-muted">
    Biaya admin Duitku {{ $feeBearer === 'merchant' ? 'ditanggung perusahaan: uang bersih = nominal − biaya admin' : 'dibayar pelanggan: uang bersih = nominal' }}.
    Biaya diambil otomatis dari Duitku setelah lunas; bila tidak tersedia, isi lewat tombol <em>Biaya admin</em>.
</p>

<div data-live-region="stats">
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Menunggu Bayar" :value="$counts['pending']" icon="bx-time" color="warning"
                :href="route('online-payments.index', ['status' => 'pending'])" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Dibayar" :value="$counts['paid']" icon="bx-check-circle" color="success"
                :href="route('online-payments.index', ['status' => 'paid'])" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Gagal / Kedaluwarsa" :value="$counts['failed']" icon="bx-x-circle" color="secondary" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Perlu Dicek" :value="$counts['needs_review']" icon="bx-error" color="danger"
                :href="route('online-payments.index', ['needs_review' => 1])" />
    </div>
</div>

</div>
<x-filter :action="route('online-payments.index')">
    <x-form.search label="Cari" placeholder="Invoice, order ID, referensi, nama" col="col-md-4" />
    <div class="col-md-3">
        <label for="filter-status" class="form-label">Status</label>
        <select id="filter-status" name="status" class="form-select">
            <option value="">Semua status</option>
            @foreach(\App\Models\OnlinePayment::STATUSES as $value => $label)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2">
        <div class="form-check mt-md-4">
            <input class="form-check-input" type="checkbox" name="needs_review" value="1" id="filter-review" @checked(request()->boolean('needs_review'))>
            <label class="form-check-label" for="filter-review">Perlu dicek</label>
        </div>
    </div>
</x-filter>

<div data-live-region="table">
<x-table>
    <caption class="visually-hidden">Transaksi pembayaran online, terbaru di atas</caption>
    <thead>
        <tr>
            <th scope="col">Waktu</th>
            <th scope="col">Tagihan</th>
            <th scope="col">Order / Referensi</th>
            <th scope="col">Metode</th>
            <th scope="col" class="text-end">Nominal</th>
            <th scope="col">Status</th>
            <th scope="col" class="text-end">Aksi</th>
        </tr>
    </thead>
    <tbody>
        @forelse($payments as $online)
            <tr>
                <td class="text-nowrap small">
                    {{ $online->created_at->format('d/m/Y H:i') }}
                    @if($online->paid_at)
                        <span class="d-block text-success">bayar {{ $online->paid_at->format('d/m H:i') }}</span>
                    @endif
                </td>
                <td>
                    @if($online->billing)
                        <a href="{{ route('billings.show', $online->billing) }}" class="fw-semibold">{{ $online->billing->invoice_number }}</a>
                        <small class="text-muted d-block">{{ $online->billing->customer_name }}</small>
                    @elseif($online->isDepositTopup())
                        <span class="badge bg-label-info">Isi saldo</span>
                        @if($online->deposit)
                            <a href="{{ route('deposits.show', $online->deposit) }}" class="fw-semibold">{{ $online->deposit->deposit_number }}</a>
                        @endif
                        <small class="text-muted d-block">{{ $online->customer?->name }}</small>
                    @else
                        -
                    @endif
                </td>
                <td class="small">
                    {{ $online->merchant_order_id }}
                    <span class="text-muted d-block">{{ $online->reference ?: '-' }}</span>
                </td>
                <td class="small">{{ $online->paymentCodeLabel() }}</td>
                <td class="text-end text-nowrap">
                    <span class="fw-semibold">@rupiah($online->amount)</span>
                    @if($online->status === 'paid')
                        @if($online->fee !== null)
                            <small class="d-block text-muted">Admin @rupiah($online->fee)@if($online->fee_source === 'manual') <span class="badge bg-label-secondary">manual</span>@endif</small>
                            <small class="d-block text-success">Bersih @rupiah($online->net_amount)</small>
                        @else
                            <small class="d-block text-warning">Biaya admin belum diketahui</small>
                        @endif
                        @if($online->settlement_date)
                            <small class="d-block text-muted">Cair {{ $online->settlement_date->format('d/m/Y') }}</small>
                        @endif
                    @endif
                </td>
                <td>
                    <x-status-badge type="online" :status="$online->status === 'pending' && $online->expires_at?->isPast() ? 'expired' : $online->status" />
                    @if($online->needs_review)
                        <small class="text-danger d-block" style="max-width: 220px;">{{ $online->review_note }}</small>
                    @endif
                </td>
                <td class="text-end">
                    @if($online->status === 'pending')
                        <form action="{{ route('online-payments.check', $online) }}" method="POST" class="d-inline">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-primary">
                                Cek Status<span class="visually-hidden"> {{ $online->merchant_order_id }}</span>
                            </button>
                        </form>
                    @endif
                    @if($online->status === 'paid')
                        <details class="d-inline-block text-start align-middle">
                            <summary class="btn btn-sm btn-outline-secondary">Biaya admin<span class="visually-hidden"> {{ $online->merchant_order_id }}</span></summary>
                            <form action="{{ route('online-payments.fee', $online) }}" method="POST" class="mt-2 d-flex gap-1" style="min-width: 200px;">
                                @csrf
                                @method('PUT')
                                <label for="fee-{{ $online->id }}" class="visually-hidden">Biaya admin {{ $online->merchant_order_id }}</label>
                                <input id="fee-{{ $online->id }}" type="number" name="fee" min="0" max="{{ (int) $online->amount }}" step="1" required
                                       value="{{ $online->fee !== null ? (int) $online->fee : '' }}" class="form-control form-control-sm" placeholder="Rp">
                                <button type="submit" class="btn btn-sm btn-primary">Simpan</button>
                            </form>
                        </details>
                    @endif
                    @if($online->payment_id)
                        <x-button.icon :href="route('payments.receipt', [$online->payment_id, 'cetak' => 1])" icon="bx-printer" label="Cetak kwitansi 58mm" variant="secondary" target="_blank" rel="noopener" />
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="7"><x-empty text="Belum ada transaksi pembayaran online." /></td>
            </tr>
        @endforelse
    </tbody>
</x-table>

<div class="mt-3">
    {{ $payments->links() }}
</div>
</div>

@endsection
