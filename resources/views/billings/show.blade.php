@extends('layouts.app')

@section('title', 'Billing '.$billing->invoice_number)

@section('content')

<x-page-header :title="'Billing '.$billing->invoice_number"
               subtitle="{{ $billing->customer_name }} · {{ \Carbon\Carbon::create($billing->billingPeriod->year, $billing->billingPeriod->month, 1)->translatedFormat('F Y') }}">
    <x-slot:actions>
        @if($listUrl = \App\Support\BillingListReturn::last())
            <a href="{{ $listUrl }}" class="btn btn-secondary">
                <i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Kembali ke Daftar
            </a>
        @endif
        @if($billing->customer)
            <a href="{{ route('customers.billing-history', $billing->customer) }}" class="btn btn-outline-secondary">
                <i class="bx bx-history me-1" aria-hidden="true"></i>Riwayat Pelanggan
            </a>
        @endif
        <a href="{{ route('billings.invoice', $billing) }}" data-print-frame class="btn btn-outline-primary">
            <i class="bx bx-printer me-1" aria-hidden="true"></i>Cetak Invoice
        </a>
        @can('notifications.remind')
        @if($billing->status === 'unpaid' && $whatsappEnabled)
            <form action="{{ route('billings.remind', $billing) }}" method="POST" class="d-inline"
                  onsubmit="return confirm('Kirim pengingat WhatsApp ke {{ addslashes($billing->customer?->phone ?? '') }}?')">
                @csrf
                <button type="submit" class="btn btn-outline-success">
                    <i class="bx bxl-whatsapp me-1" aria-hidden="true"></i>Kirim Pengingat
                </button>
            </form>
        @endif
        @endcan
        @if($manualEditable)
            <a href="{{ route('manual-billings.customer', $billing->customer_id) }}" class="btn btn-outline-secondary">
                <i class="bx bx-edit me-1" aria-hidden="true"></i>Tagihan Manual
            </a>
        @endif
        @can('billings.takedown')
        @if(($billing->status !== 'paid' || $billing->isFree()) && (float) $totalPaid == 0.0 && ! $billing->isOpening() && ! $billing->isMitraInvoice())
            <a href="{{ route('billings.correction', $billing) }}" class="btn btn-outline-danger">
                <i class="bx bx-revision me-1" aria-hidden="true"></i>{{ $billing->status === 'cancelled' ? 'Terbitkan Ulang' : 'Take Down & Koreksi' }}
            </a>
        @endif
        @elsecan('billings.takedown-request')
        @if(($billing->status === 'unpaid' || $billing->isFree()) && (float) $totalPaid == 0.0 && ! $pendingTakedown && ! $billing->isOpening() && ! $billing->isMitraInvoice())
            <a href="{{ route('billings.correction', $billing) }}" class="btn btn-outline-danger">
                <i class="bx bx-revision me-1" aria-hidden="true"></i>Ajukan Take Down
            </a>
        @endif
        @endcan
        @can('payments.create')
        @if($billing->status === 'unpaid')
            <a href="{{ route('billings.payments.create', $billing) }}" class="btn btn-success">
                <i class="bx bx-money me-1" aria-hidden="true"></i>Catat Pembayaran
            </a>
        @endif
        @endcan
    </x-slot:actions>
</x-page-header>

@include('payments._receipt-alert')

@if($pendingTakedown)
    <div class="alert alert-warning" role="status">
        <i class="bx bx-time me-1" aria-hidden="true"></i>Take down diajukan {{ $pendingTakedown->requester?->name }}, menunggu persetujuan admin: {{ $pendingTakedown->reason }}
        @canany(['billings.takedown', 'billings.takedown-request'])<a href="{{ route('billing-takedowns.index') }}" class="alert-link">Lihat pengajuan</a>@endcanany
    </div>
@endif

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card h-100"><div class="card-body">
            <p class="text-muted small mb-1">Status</p>
            <x-status-badge type="billing" :status="$billing->status" :overdue="$billing->isOverdue()" class="fs-6" />
            @if($billing->isOverdue())
                <small class="text-danger d-block mt-1">{{ $billing->daysPastDue() }} hari lewat jatuh tempo</small>
            @elseif($billing->status === 'cancelled' && ($takedown = $billing->prorate_snapshot['takedown'] ?? null))
                <small class="text-muted d-block mt-1">{{ \Carbon\Carbon::parse($takedown['at'])->format('d/m/Y H:i') }} oleh {{ $takedown['by'] }}: {{ $takedown['reason'] }}</small>
            @elseif($billing->paid_at)
                <small class="text-muted d-block mt-1">Lunas {{ $billing->paid_at->format('d/m/Y') }}</small>
            @endif
        </div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Total Tagihan" :value="$billing->total_amount" money icon="bx-receipt" color="primary"
                hint="Jatuh tempo {{ $billing->due_date->format('d/m/Y') }}" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Sudah Dibayar" :value="$totalPaid" money icon="bx-check-circle" color="success" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Sisa Tagihan" :value="$billing->outstandingAmount()" money icon="bx-wallet"
                :color="$billing->outstandingAmount() > 0 ? 'warning' : 'success'" />
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-5">
        <x-card title="Informasi Tagihan" class="mb-4">
            <dl class="row small mb-0">
                <dt class="col-5 text-muted fw-normal">Pelanggan</dt>
                <dd class="col-7">
                    @if($billing->customer)
                        <a href="{{ route('customers.show', $billing->customer) }}"><x-customer-name :customer="$billing->customer" :name="$billing->customer_name" /></a>
                        @if($billing->customer->trashed())<span class="badge bg-label-secondary ms-1">Arsip</span>@endif
                        <br><a href="tel:{{ $billing->customer->phone }}" class="text-muted">{{ $billing->customer->phone }}</a>
                    @else
                        <x-customer-name :customer="$billing->customer" :name="$billing->customer_name" />
                    @endif
                </dd>

                <dt class="col-5 text-muted fw-normal">No. Layanan</dt>
                <dd class="col-7">{{ $billing->service_number }}</dd>

                <dt class="col-5 text-muted fw-normal">Paket</dt>
                <dd class="col-7">{{ $billing->package_name }}</dd>

                <dt class="col-5 text-muted fw-normal">Periode</dt>
                <dd class="col-7">
                    {{ $billing->billingPeriod->code }}
                    @if($billing->billing_type !== \App\Models\Billing::TYPE_REGULAR)
                        <span class="badge bg-label-info ms-1">{{ $billing->typeLabel() }}</span>
                    @endif
                </dd>

                @if($billing->period_start && $billing->period_end)
                    <dt class="col-5 text-muted fw-normal">{{ $billing->isPostpaid() ? 'Pemakaian (bayar di akhir)' : 'Masa layanan' }}</dt>
                    <dd class="col-7">{{ $billing->period_start->format('d/m/Y') }} – {{ $billing->period_end->format('d/m/Y') }}</dd>
                @endif

                <dt class="col-5 text-muted fw-normal">Jatuh Tempo</dt>
                <dd class="col-7">{{ $billing->due_date->translatedFormat('d F Y') }}</dd>

                @if($billing->notes)
                    <dt class="col-5 text-muted fw-normal">Catatan</dt>
                    <dd class="col-7">{{ $billing->notes }}</dd>
                @endif
            </dl>
        </x-card>

        <x-card title="Rincian">
            <table class="table table-sm mb-0">
                <caption class="visually-hidden">Rincian tagihan</caption>
                <tbody>
                    @if($opening = $billing->openingInfo())
                        <tr>
                            <th scope="row" class="fw-normal">
                                Tagihan {{ $opening['month'] ? \Carbon\Carbon::createFromFormat('!Y-m', $opening['month'])->translatedFormat('F Y') : '' }} (pembukuan lama)
                                <small class="text-muted d-block">{{ $billing->isManual() ? 'Tagihan manual (migrasi)' : 'Saldo awal batch '.$opening['batch'] }}@if($opening['note']) · {{ $opening['note'] }}@endif</small>
                            </th>
                            <td class="text-end">@rupiah($opening['original_amount'])</td>
                        </tr>
                        @if($opening['paid_before_cutover'] > 0)
                            <tr><th scope="row" class="fw-normal">Dibayar sebelum migrasi</th><td class="text-end">−@rupiah($opening['paid_before_cutover'])</td></tr>
                        @endif
                    @else
                    @if($mitraRows = $billing->mitraInvoiceRows())
                        @foreach($mitraRows as $row)
                            <tr><th scope="row" class="fw-normal">{{ $row['description'] }}
                                @if($row['note'])<small class="text-muted d-block">{{ $row['note'] }}</small>@endif</th>
                                <td class="text-end">{{ $row['amount'] < 0 ? '−' : '' }}@rupiah(abs($row['amount']))</td></tr>
                        @endforeach
                        @if($internetRows = $billing->mitraInternetRows())
                            {{-- Rincian tagihan internet: hanya informasi, tidak masuk total tagihan. --}}
                            <tr><th scope="row" colspan="2" class="pt-3">Rincian tagihan internet <small class="text-muted fw-normal">(informasi, tidak ditagih)</small></th></tr>
                            @foreach($internetRows as $row)
                                <tr class="text-muted"><th scope="row" class="fw-normal ps-3">{{ $row['description'] }}
                                    @if($row['note'])<small class="d-block">{{ $row['note'] }}</small>@endif</th>
                                    <td class="text-end">{{ $row['amount'] < 0 ? '−' : '' }}@rupiah(abs($row['amount']))</td></tr>
                            @endforeach
                            <tr class="text-muted"><th scope="row" class="fw-normal ps-3">Total tagihan internet</th><td class="text-end">@rupiah($billing->mitraInternetTotal())</td></tr>
                            <tr><th scope="row" class="fw-normal ps-3">Cashback (tagihan − tagihan internet)</th><td class="text-end">@rupiah($billing->mitraCashback())</td></tr>
                        @endif
                    @elseif($billing->price_breakdown)
                        <tr><th scope="row" class="fw-normal">Harga pokok kesepakatan</th><td class="text-end">@rupiah($billing->price_breakdown['base_price'])</td></tr>
                        @foreach($billing->price_breakdown['components'] ?? [] as $component)
                            <tr><th scope="row" class="fw-normal ps-3">+ {{ $component['name'] }}
                                <small class="text-muted">@if(($component['type'] ?? '') === 'percent'){{ rtrim(rtrim(number_format((float) $component['value'], 4, ',', '.'), '0'), ',') }}% @endif{{ \App\Services\CustomerService\DedicatedPricing::basisLabel($component, $billing->price_breakdown['components']) }}</small></th>
                                <td class="text-end">@rupiah($component['amount'] ?? 0)</td></tr>
                        @endforeach
                    @endif
                    <tr><th scope="row" class="fw-normal">Harga bulanan</th><td class="text-end">@rupiah($billing->monthly_price)</td></tr>
                    @endif
                    @if($billing->priceChangePieces())
                        @foreach($billing->priceChangePieces() as $piece)
                            <tr>
                                <th scope="row" class="fw-normal">
                                    {{ \Carbon\Carbon::parse($piece['start'])->format('d/m') }}–{{ \Carbon\Carbon::parse($piece['end'])->format('d/m/Y') }}
                                    <small class="text-muted d-block">{{ $piece['days'] }} dari {{ $billing->period_days }} hari × @rupiah($piece['price'])/bulan (ubah paket)</small>
                                </th>
                                <td class="text-end">@rupiah($piece['amount'])</td>
                            </tr>
                        @endforeach
                        <tr><th scope="row" class="fw-normal">Langganan siklus ini</th><td class="text-end">@rupiah($billing->subscriptionAmount())</td></tr>
                    @elseif($billing->isProrated() || $billing->billed_days === 0)
                        <tr>
                            <th scope="row" class="fw-normal">
                                Prorata {{ $billing->billed_days }} dari {{ $billing->period_days }} hari
                                <small class="text-muted d-block">
                                    @foreach($billing->prorate_snapshot['segments'] ?? [] as [$from, $to])
                                        {{ \Carbon\Carbon::parse($from)->format('d/m') }}–{{ \Carbon\Carbon::parse($to)->format('d/m/Y') }}@if(! $loop->last), @endif
                                    @endforeach
                                    · {{ $billing->prorate_snapshot['reason'] ?? '' }}
                                </small>
                            </th>
                            <td class="text-end">@rupiah($billing->subscriptionAmount())</td>
                        </tr>
                    @endif
                    @if((float) $billing->installation_fee > 0)
                        <tr><th scope="row" class="fw-normal">Biaya instalasi</th><td class="text-end">@rupiah($billing->installation_fee)</td></tr>
                    @endif
                    @if((float) $billing->discount > 0)
                        @forelse($billing->compensationApplications as $application)
                            <tr>
                                <th scope="row" class="fw-normal">
                                    Kompensasi
                                    @can('compensations.view')
                                        <a href="{{ route('compensations.show', $application->customer_compensation_id) }}">{{ $application->compensation?->compensation_number }}</a>
                                    @else
                                        {{ $application->compensation?->compensation_number }}
                                    @endcan
                                </th>
                                <td class="text-end">− @rupiah($application->amount)</td>
                            </tr>
                        @empty
                            <tr><th scope="row" class="fw-normal">Diskon</th><td class="text-end">− @rupiah($billing->discount)</td></tr>
                        @endforelse
                    @endif
                    @if((float) $billing->tax > 0)
                        <tr><th scope="row" class="fw-normal">Pajak</th><td class="text-end">@rupiah($billing->tax)</td></tr>
                    @endif
                    <tr class="fw-semibold"><th scope="row">Total</th><td class="text-end">@rupiah($billing->total_amount)</td></tr>
                </tbody>
            </table>
        </x-card>
    </div>

    <div class="col-lg-7">
        <x-card>
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h5 mb-0">Riwayat Pembayaran</h2>
                @can('payments.create')
                @if($billing->status === 'unpaid')
                    <a href="{{ route('billings.payments.create', $billing) }}" class="btn btn-sm btn-success">
                        <i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah
                    </a>
                @endif
                @endcan
            </div>

            @if($availableDeposit > 0)
                @can('deposits.allocate')
                <form action="{{ route('billings.allocate-deposit', $billing) }}" method="POST"
                      class="alert alert-info d-flex flex-wrap align-items-end gap-2" role="status">
                    @csrf
                    <div class="me-auto">
                        Saldo deposit tersedia untuk layanan ini: <strong>@rupiah($availableDeposit)</strong>
                    </div>
                    <div>
                        <label for="allocate-amount" class="form-label small mb-0">Nominal (kosong = sebanyak mungkin)</label>
                        <input type="number" id="allocate-amount" name="amount" min="1" step="1" class="form-control form-control-sm"
                               max="{{ min($availableDeposit, $billing->outstandingAmount()) }}">
                    </div>
                    <button type="submit" class="btn btn-sm btn-info">Bayar dari Saldo</button>
                </form>
                @endcan
            @endif

            @if($billing->payments->isEmpty())
                <x-empty text="Belum ada pembayaran." />
            @else
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <caption class="visually-hidden">Riwayat pembayaran</caption>
                        <thead>
                            <tr>
                                <th scope="col">Tanggal</th>
                                <th scope="col">Metode</th>
                                <th scope="col">Referensi / Catatan</th>
                                <th scope="col" class="text-end">Nominal</th>
                                <th scope="col">Verifikasi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($billing->payments->sortBy('payment_date') as $payment)
                                <tr>
                                    <td class="text-nowrap">{{ $payment->payment_date->format('d/m/Y') }}</td>
                                    <td>
                                        {{ $payment->methodLabel() }}
                                        @if($payment->isFromDeposit())
                                            <span class="badge bg-label-info d-block mt-1" title="Tidak dihitung sebagai uang masuk baru & target penagihan">Deposit</span>
                                        @endif
                                        @if($payment->bankLabel())
                                            <small class="d-block fw-semibold">{{ $payment->bankLabel() }}</small>
                                            @if($payment->sender_account_name || $payment->sender_account_number)<small class="d-block text-muted">{{ trim($payment->sender_account_name.' '.$payment->sender_account_number) }}</small>@endif
                                            @if($payment->transfer_date)<small class="d-block text-muted">transfer {{ $payment->transfer_date->format('d/m/Y') }}</small>@endif
                                        @endif
                                        @if($payment->isCashPending())
                                            <small class="d-block text-warning">belum diterima finance</small>
                                        @elseif($payment->cash_account_id)
                                            <small class="d-block text-muted">ke {{ $payment->cashAccount?->name }}</small>
                                        @endif
                                        @if($payment->proof_path)
                                            <small class="d-block"><x-proof-link :href="route('money-proof', 'bayar-'.$payment->id)" :path="$payment->proof_path" :title="'Bukti pembayaran '.$billing->invoice_number">Lihat bukti</x-proof-link></small>
                                        @endif
                                        @if($payment->destinationLabel())
                                            <small class="d-block text-muted">ke rek. {{ $payment->destinationLabel() }}</small>
                                        @endif
                                        <small class="d-block text-muted">oleh {{ $payment->creator?->name ?? 'Sistem' }}</small>
                                        @if($pendingCancellations->has($payment->id))
                                            <span class="badge bg-label-danger d-block mt-1" title="{{ $pendingCancellations[$payment->id]->reason }}">Pembatalan diajukan</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($payment->depositAllocation?->deposit && auth()->user()->can('deposits.view'))
                                            <a href="{{ route('deposits.show', $payment->depositAllocation->deposit) }}">{{ $payment->reference_number }}</a>
                                        @else
                                            {{ $payment->reference_number ?: '-' }}
                                        @endif
                                        @if($payment->notes)<small class="text-muted d-block">{{ $payment->notes }}</small>@endif
                                    </td>
                                    <td class="text-end text-nowrap">@rupiah($payment->amount)</td>
                                    <td class="small text-nowrap">
                                        @if($payment->isVerified())
                                            <span class="badge bg-label-success">Terverifikasi</span>
                                            <small class="d-block text-muted">{{ $payment->verifier?->name }}</small>
                                        @else
                                            <span class="badge bg-label-warning">Belum</span>
                                        @endif
                                        <span class="d-block mt-1">
                                            @unless($payment->isFromDeposit())
                                                <a href="{{ route('payments.receipt', $payment) }}" target="_blank" rel="noopener" class="btn btn-sm btn-icon btn-outline-secondary" title="Cetak kwitansi 58mm" aria-label="Cetak kwitansi pembayaran (tab baru)"><i class="bx bx-printer" aria-hidden="true"></i></a>
                                            @endunless
                                            <x-comment-link :subject="$payment" label="Diskusi pembayaran" />
                                            @can('payments.verify')
                                                @if(! $payment->isVerified() && $payment->canBeVerifiedBy(auth()->user()))
                                                    <form action="{{ route('payments.verify', $payment) }}" method="POST" class="d-inline">@csrf
                                                        <button class="btn btn-sm btn-icon btn-outline-success" title="Tandai terverifikasi" aria-label="Verifikasi pembayaran"><i class="bx bx-check" aria-hidden="true"></i></button>
                                                    </form>
                                                @endif
                                            @endcan
                                            @can('payments.manage')
                                                @unless(in_array($payment->payment_method, ['deposit', 'duitku'], true))
                                                    <a href="{{ route('payments.edit', $payment) }}" class="btn btn-sm btn-icon btn-outline-warning" title="Ubah info pembayaran" aria-label="Ubah info pembayaran"><i class="bx bx-edit" aria-hidden="true"></i></a>
                                                @endunless
                                            @endcan
                                            @if($canCancelPayments && array_key_exists((string) $payment->payment_method, \App\Models\Payment::METHODS))
                                                <a href="{{ route('payments.cancel', $payment) }}" class="btn btn-sm btn-icon btn-outline-danger" title="Batalkan pembayaran (salah catat)" aria-label="Batalkan pembayaran salah catat"><i class="bx bx-x-circle" aria-hidden="true"></i></a>
                                            @endif
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <th scope="row" colspan="3" class="text-end">Total dibayar</th>
                                <th class="text-end text-nowrap">@rupiah($totalPaid)</th>
                                <th></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </x-card>

        @can('payments.online')
        <x-card class="mt-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h5 mb-0">Pembayaran Online</h2>
                <a href="{{ route('online-payments.index', ['search' => $billing->invoice_number]) }}" class="small">Lihat semua</a>
            </div>

            @if(! $onlineEnabled)
                <p class="text-muted small mb-0">Pembayaran online (Duitku) belum diaktifkan. Lihat <code>docs/OPERATIONS.md</code>.</p>
            @elseif($onlineTestMode ?? false)
                <p class="text-warning small mb-0">Duitku masih mode sandbox (uji coba): link bayar online tidak diberikan ke pelanggan sampai akun Duitku produksi aktif.</p>
            @elseif($payLink)
                <label for="pay-link" class="form-label small">Link bayar untuk pelanggan</label>
                <div class="input-group input-group-sm mb-2">
                    <input id="pay-link" type="text" class="form-control" value="{{ $payLink }}" readonly>
                    <button type="button" class="btn btn-outline-primary" data-copy="#pay-link">
                        <i class="bx bx-copy me-1" aria-hidden="true"></i>Salin
                    </button>
                </div>
                <p class="small text-muted mb-3">
                    Kirim lewat WhatsApp, atau tambahkan kode <code>{link_bayar}</code> pada template pengingat di Konfigurasi.
                    Pembayaran yang berhasil tercatat otomatis.
                </p>
            @else
                <p class="text-muted small mb-3">Tagihan sudah lunas / tidak dapat dibayar online.</p>
            @endif

            @if($onlinePayments->isNotEmpty())
                <ul class="list-unstyled mb-0">
                    @foreach($onlinePayments as $online)
                        <li class="d-flex justify-content-between align-items-start border-top py-2 small gap-2">
                            <div>
                                <span class="fw-semibold">{{ $online->merchant_order_id }}</span>
                                <span class="d-block text-muted">
                                    @rupiah($online->amount) · {{ $online->paymentCodeLabel() }} · {{ $online->created_at->format('d/m/Y H:i') }}
                                </span>
                                @if($online->needs_review)
                                    <span class="d-block text-danger">{{ $online->review_note }}</span>
                                @endif
                            </div>
                            <div class="text-end">
                                <x-status-badge type="online" :status="$online->status" />
                                @if($online->status === 'pending')
                                    <form action="{{ route('online-payments.check', $online) }}" method="POST" class="mt-1">
                                        @csrf
                                        <button type="submit" class="btn btn-link btn-sm p-0">Cek Status<span class="visually-hidden"> {{ $online->merchant_order_id }}</span></button>
                                    </form>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
        @endcan
        <x-card class="mt-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h5 mb-0">Notifikasi</h2>
                @can('notifications.view')
                <a href="{{ route('notifications.index', ['search' => $billing->invoice_number]) }}" class="small">Lihat semua</a>
                @endcan
            </div>

            @if($notifications->isEmpty())
                <p class="text-muted small mb-0">
                    Belum ada notifikasi untuk tagihan ini.
                    @unless($whatsappEnabled)
                        Notifikasi WhatsApp masih nonaktif — aktifkan di <a href="{{ route('configurations.index') }}#notifikasi">Konfigurasi</a>.
                    @endunless
                </p>
            @else
                <ul class="list-unstyled mb-0 small">
                    @foreach($notifications as $log)
                        <li class="d-flex justify-content-between gap-2 py-2 {{ $loop->last ? '' : 'border-bottom' }}">
                            <span>
                                <i class="bx {{ $log->channel === 'whatsapp' ? 'bxl-whatsapp' : 'bxl-telegram' }}" aria-hidden="true"></i>
                                {{ $log->typeLabel() }}
                                <span class="text-muted">· {{ $log->created_at->format('d/m/Y H:i') }}</span>
                            </span>
                            <x-status-badge type="notification" :status="$log->status" />
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
    </div>
</div>

<x-comments :subject="$billing" title="Diskusi & evaluasi tagihan" />

@push('scripts')
<script>
    document.querySelectorAll('[data-copy]').forEach(function (button) {
        button.addEventListener('click', function () {
            var input = document.querySelector(button.dataset.copy);
            input.select();
            var done = function () { button.innerHTML = '<i class="bx bx-check me-1" aria-hidden="true"></i>Tersalin'; };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(input.value).then(done);
            } else {
                document.execCommand('copy');
                done();
            }
        });
    });
</script>
@endpush

@endsection
