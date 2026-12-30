{{-- Isi invoice, dipakai admin (billings.invoice), portal mitra & portal pelanggan (portal.billings.invoice).
     Tata letak A4 ala invoice ISP: kop perusahaan, ringkasan invoice, pelanggan & layanan, rincian, total,
     riwayat pembayaran / cara bayar, catatan. Gaya ada di bawah (.inv-*), ikut terbawa saat dicetak. --}}
@php
    $invoicePayments = $billing->payments->sortBy(fn ($p) => [$p->payment_date?->timestamp, $p->id])->values();
    $paidOn = $billing->status === 'paid' ? ($invoicePayments->last()?->payment_date ?? $billing->paid_at) : null;
    $customer = $billing->customer;
    $rupiah = fn ($amount) => 'Rp '.number_format((float) $amount, 0, ',', '.');
    [$statusLabel, $statusClass] = match (true) {
        $billing->status === 'paid' => ['LUNAS', 'paid'],
        $billing->status === 'cancelled' => ['DIBATALKAN', 'void'],
        $billing->isOverdue() => ['LEWAT JATUH TEMPO', 'overdue'],
        default => ['BELUM LUNAS', 'unpaid'],
    };
    $logoSrc = \App\Services\PublicCatalog\PublicCatalogService::logoUrl($companyLogo);
    $bankAccounts = $billing->status === 'paid' || $billing->status === 'cancelled'
        ? collect()
        : \App\Models\CompanyBankAccount::active()->ordered()->get();
    $rowNo = 0;
@endphp

<div class="card inv">
    <div class="inv-sheet">

        {{-- Kop --}}
        <header class="inv-head">
            <div class="inv-brand">
                @if($logoSrc)
                    <img src="{{ $logoSrc }}" alt="{{ $companyName }}" class="inv-logo" onerror="this.remove()">
                @endif
                <div>
                    <div class="inv-company">{{ $companyName }}</div>
                    @if($companyShortName && $companyShortName !== $companyName)
                        <div class="inv-company-short">{{ $companyShortName }}</div>
                    @endif
                    <div class="inv-company-contact">
                        @if($companyAddress)<div>{{ $companyAddress }}</div>@endif
                        @if($companyPhone || $companyEmail)
                            <div>
                                @if($companyPhone)Telp. {{ $companyPhone }}@endif
                                @if($companyPhone && $companyEmail) &middot; @endif
                                @if($companyEmail){{ $companyEmail }}@endif
                            </div>
                        @endif
                    </div>
                </div>
            </div>
            <div class="inv-title-block">
                <div class="inv-title">INVOICE</div>
                <div class="inv-number">{{ $billing->invoice_number }}</div>
                <span class="inv-status inv-status-{{ $statusClass }}">{{ $statusLabel }}</span>
            </div>
        </header>

        {{-- Ringkasan --}}
        <div class="inv-meta">
            <div>
                <span class="inv-label">Tanggal Invoice</span>
                <span class="inv-value">{{ $billing->billingPeriod->billing_date->format('d-m-Y') }}</span>
            </div>
            <div>
                <span class="inv-label">Periode</span>
                <span class="inv-value">{{ $billing->billingPeriod->code }}</span>
            </div>
            <div>
                <span class="inv-label">Jatuh Tempo</span>
                <span class="inv-value">{{ $billing->due_date->format('d-m-Y') }}</span>
            </div>
            @if($paidOn)
                <div>
                    <span class="inv-label">Tanggal Bayar</span>
                    <span class="inv-value">{{ $paidOn->format('d-m-Y') }}</span>
                </div>
            @else
                <div class="inv-meta-due">
                    <span class="inv-label">Total Tagihan</span>
                    <span class="inv-value">{{ $rupiah($remainingAmount) }}</span>
                </div>
            @endif
        </div>

        {{-- Pelanggan & layanan --}}
        <div class="inv-parties">
            <div>
                <div class="inv-section-title">Ditagihkan Kepada</div>
                <div class="inv-party-name"><x-customer-name :customer="$customer" :name="$billing->customer_name" /></div>
                @if($customer?->customer_code)<div>ID Pelanggan: {{ $customer->customer_code }}</div>@endif
                @if($customer?->address || $customer?->village)
                    <div>{{ collect([$customer?->address, $customer?->village])->filter()->implode(', ') }}</div>
                @endif
                @if($customer?->phone)<div>Telp. {{ $customer->phone }}</div>@endif
            </div>
            <div>
                <div class="inv-section-title">Detail Layanan</div>
                <div class="inv-party-name">{{ $billing->package_name ? 'Paket '.$billing->package_name : 'Layanan Internet' }}</div>
                <div>No. Layanan: {{ $billing->service_number }}</div>
                @if($billing->period_start && $billing->period_end)
                    <div>{{ $billing->isPostpaid() ? 'Pemakaian' : 'Masa layanan' }}: {{ $billing->period_start->format('d/m/Y') }} – {{ $billing->period_end->format('d/m/Y') }}</div>
                @endif
            </div>
        </div>

        {{-- Rincian --}}
        <table class="inv-table">
            <thead>
                <tr>
                    <th class="inv-col-no">No</th>
                    <th>Deskripsi</th>
                    <th class="text-end">Jumlah</th>
                </tr>
            </thead>
            <tbody>
                @if($mitraRows = $billing->mitraInvoiceRows())
                    {{-- Invoice mitra reseller: baris bandwidth prorata / biaya admin & BHP USO / pokok tagihan. --}}
                    @foreach($mitraRows as $row)
                        <tr>
                            <td class="inv-col-no">{{ ++$rowNo }}</td>
                            <td>
                                {{ $row['description'] }}
                                @if($row['note'])<small class="inv-note">{{ $row['note'] }}</small>@endif
                            </td>
                            <td class="text-end">{{ $row['amount'] < 0 ? '- ' : '' }}{{ $rupiah(abs($row['amount'])) }}</td>
                        </tr>
                    @endforeach
                @else
                    <tr>
                        <td class="inv-col-no">{{ ++$rowNo }}</td>
                        <td>
                            Paket {{ $billing->package_name }}
                            @if($billing->price_breakdown)
                                {{-- Dedicated / mitra: rincian harga bulanan kesepakatan. --}}
                                <small class="inv-note">
                                    Harga pokok Rp {{ number_format((float) $billing->price_breakdown['base_price'], 0, ',', '.') }}@if($billing->price_breakdown['bandwidth_down'] ?? null) ({{ $billing->price_breakdown['bandwidth_down'] }}/{{ $billing->price_breakdown['bandwidth_up'] ?? $billing->price_breakdown['bandwidth_down'] }} Mbps)@endif
                                    @foreach($billing->price_breakdown['components'] ?? [] as $component)
                                        + {{ $component['name'] }}@if(($component['type'] ?? '') === 'percent') {{ rtrim(rtrim(number_format((float) $component['value'], 4, ',', '.'), '0'), ',') }}%@endif Rp {{ number_format((float) ($component['amount'] ?? 0), 0, ',', '.') }}
                                    @endforeach
                                    = Rp {{ number_format((float) $billing->price_breakdown['total'], 0, ',', '.') }}/bulan
                                </small>
                            @endif
                            @if($billing->period_start && $billing->period_end)
                                <small class="inv-note">
                                    {{ $billing->isPostpaid() ? 'Pemakaian (bayar di akhir)' : 'Masa layanan' }} {{ $billing->period_start->format('d/m/Y') }} – {{ $billing->period_end->format('d/m/Y') }}
                                </small>
                            @endif
                            @if(($opening = $billing->openingInfo()) && (! $billing->isManual() || $opening['paid_before_cutover'] > 0))
                                <small class="inv-note">
                                    {{ $billing->isManual() ? 'Tagihan' : 'Sisa tagihan dari pembukuan lama:' }} Rp {{ number_format($opening['original_amount'], 0, ',', '.') }}@if($opening['paid_before_cutover'] > 0), sudah dibayar Rp {{ number_format($opening['paid_before_cutover'], 0, ',', '.') }}@endif
                                </small>
                            @endif
                            @if($billing->priceChangePieces())
                                @foreach($billing->priceChangePieces() as $piece)
                                    <small class="inv-note">
                                        {{ \Carbon\Carbon::parse($piece['start'])->format('d/m/Y') }} – {{ \Carbon\Carbon::parse($piece['end'])->format('d/m/Y') }}:
                                        {{ $piece['days'] }} dari {{ $billing->period_days }} hari × Rp {{ number_format($piece['price'], 0, ',', '.') }}/bulan
                                    </small>
                                @endforeach
                            @elseif($billing->isProrated())
                                <small class="inv-note">
                                    Prorata {{ $billing->billed_days }} dari {{ $billing->period_days }} hari
                                    (@foreach($billing->prorate_snapshot['segments'] ?? [] as [$from, $to]){{ \Carbon\Carbon::parse($from)->format('d/m/Y') }} – {{ \Carbon\Carbon::parse($to)->format('d/m/Y') }}@if(! $loop->last), @endif @endforeach)
                                    × Rp {{ number_format($billing->monthly_price, 0, ',', '.') }}/bulan
                                </small>
                            @endif
                        </td>
                        <td class="text-end">{{ $rupiah($billing->subscriptionAmount()) }}</td>
                    </tr>
                @endif

                @if($billing->installation_fee > 0)
                    <tr>
                        <td class="inv-col-no">{{ ++$rowNo }}</td>
                        <td>Biaya Instalasi</td>
                        <td class="text-end">{{ $rupiah($billing->installation_fee) }}</td>
                    </tr>
                @endif

                @if($billing->discount > 0)
                    <tr>
                        <td class="inv-col-no">{{ ++$rowNo }}</td>
                        <td>Kompensasi / Diskon</td>
                        <td class="text-end">- {{ $rupiah($billing->discount) }}</td>
                    </tr>
                @endif

                @if($billing->tax > 0)
                    <tr>
                        <td class="inv-col-no">{{ ++$rowNo }}</td>
                        <td>Pajak</td>
                        <td class="text-end">{{ $rupiah($billing->tax) }}</td>
                    </tr>
                @endif
            </tbody>
        </table>

        {{-- Pembayaran & total --}}
        <div class="inv-bottom">
            <div class="inv-pay-info">
                @if($invoicePayments->isNotEmpty())
                    <div class="inv-section-title">Riwayat Pembayaran</div>
                    <table class="inv-mini">
                        @foreach($invoicePayments as $invoicePayment)
                            <tr>
                                <td>{{ $invoicePayment->payment_date->format('d-m-Y') }}</td>
                                <td>{{ $invoicePayment->methodLabel() }}</td>
                                <td class="text-end">{{ $rupiah($invoicePayment->amount) }}</td>
                            </tr>
                        @endforeach
                    </table>
                @endif
                @if($statusClass === 'paid')
                    <div class="inv-stamp" aria-hidden="true">LUNAS</div>
                @endif
                @if($bankAccounts->isNotEmpty())
                    <div class="inv-section-title">Cara Pembayaran</div>
                    <div class="inv-muted mb-1">Transfer ke salah satu rekening berikut, cantumkan nomor invoice pada berita transfer:</div>
                    <table class="inv-mini">
                        @foreach($bankAccounts as $account)
                            <tr>
                                <td><strong>{{ $account->bankLabel() }}</strong></td>
                                <td>{{ $account->account_number }}</td>
                                <td>a.n. {{ $account->account_name }}</td>
                            </tr>
                        @endforeach
                    </table>
                @endif
            </div>

            <table class="inv-totals">
                <tr class="inv-total-grand">
                    <th>Total Tagihan</th>
                    <td>{{ $rupiah($billing->total_amount) }}</td>
                </tr>
                <tr>
                    <th>Total Dibayar</th>
                    <td>{{ $rupiah($totalPaid) }}</td>
                </tr>
                <tr class="inv-total-due {{ $remainingAmount > 0 ? '' : 'is-zero' }}">
                    <th>Sisa Tagihan</th>
                    <td>{{ $rupiah($remainingAmount) }}</td>
                </tr>
            </table>
        </div>

        @if($internetRows = $billing->mitraInternetRows())
            {{-- Invoice mitra: lampiran rincian tagihan internet (invoice 2), hanya informasi, bukan tagihan. --}}
            <div class="inv-attachment">
                <div class="inv-section-title">Rincian Tagihan Internet (informasi, lampiran {{ $billing->invoice_number }})</div>
                <div class="inv-muted mb-2">Tidak perlu dibayar. Selisih total tagihan dengan rincian ini dikembalikan ke mitra sebagai cashback.</div>
                <table class="inv-table inv-table-sm">
                    <tbody>
                        @foreach($internetRows as $row)
                            <tr>
                                <td>
                                    {{ $row['description'] }}
                                    @if($row['note'])<small class="inv-note">{{ $row['note'] }}</small>@endif
                                </td>
                                <td class="text-end">{{ $row['amount'] < 0 ? '- ' : '' }}{{ $rupiah(abs($row['amount'])) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr><th>Total tagihan internet</th><th class="text-end">{{ $rupiah($billing->mitraInternetTotal()) }}</th></tr>
                        <tr><th>Cashback (total tagihan − tagihan internet)</th><th class="text-end">{{ $rupiah($billing->mitraCashback()) }}</th></tr>
                    </tfoot>
                </table>
            </div>
        @endif

        <footer class="inv-foot">
            <div class="inv-thanks">Terima kasih telah menggunakan layanan {{ $companyShortName ?: $companyName }}.</div>
            <div>Invoice ini dibuat otomatis oleh sistem berdasarkan data billing dan sah tanpa tanda tangan.
                @if($companyPhone)Pertanyaan tagihan: {{ $companyPhone }}.@endif</div>
        </footer>
    </div>
</div>

<style>
    .inv { --inv-accent: #3b4cca; --inv-ink: #1f2937; --inv-muted: #6b7280; --inv-line: #e5e7eb; --inv-soft: #f5f7fb;
        font-family: 'Public Sans', 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif; color: var(--inv-ink);
        font-size: 13.5px; line-height: 1.5; max-width: 860px; margin: 0 auto; overflow: hidden; }
    .inv-sheet { position: relative; padding: 0 2.5rem 2rem; border-top: 6px solid var(--inv-accent); }
    .inv .text-end { text-align: right; }
    .inv-head { display: flex; justify-content: space-between; gap: 1.5rem; padding: 1.75rem 0 1.25rem; border-bottom: 1px solid var(--inv-line); }
    .inv-brand { display: flex; gap: 1rem; align-items: flex-start; }
    .inv-logo { max-height: 64px; max-width: 160px; object-fit: contain; }
    .inv-company { font-size: 1.2rem; font-weight: 700; color: var(--inv-ink); }
    .inv-company-short { font-size: .8rem; font-weight: 600; color: var(--inv-accent); text-transform: uppercase; letter-spacing: .06em; }
    .inv-company-contact { margin-top: .35rem; font-size: .8rem; color: var(--inv-muted); }
    .inv-title-block { text-align: right; white-space: nowrap; }
    .inv-title { font-size: 2rem; font-weight: 800; letter-spacing: .12em; color: var(--inv-accent); line-height: 1; }
    .inv-number { margin: .4rem 0 .5rem; font-weight: 600; font-size: .95rem; }
    .inv-status { display: inline-block; padding: .2rem .7rem; border-radius: 999px; font-size: .72rem; font-weight: 700; letter-spacing: .06em; border: 1px solid; }
    .inv-status-paid { color: #047857; background: #ecfdf5; border-color: #a7f3d0; }
    .inv-status-unpaid { color: #b45309; background: #fffbeb; border-color: #fde68a; }
    .inv-status-overdue { color: #b91c1c; background: #fef2f2; border-color: #fecaca; }
    .inv-status-void { color: #374151; background: #f3f4f6; border-color: #d1d5db; }
    .inv-meta { display: grid; grid-template-columns: repeat(4, 1fr); margin: 1.25rem 0; background: var(--inv-soft); border-radius: 8px; }
    .inv-meta > div { padding: .7rem 1rem; border-right: 1px solid #fff; }
    .inv-meta > div:last-child { border-right: 0; }
    .inv-label { display: block; font-size: .7rem; color: var(--inv-muted); text-transform: uppercase; letter-spacing: .05em; }
    .inv-value { display: block; font-weight: 600; font-size: .95rem; }
    .inv-meta-due .inv-value { color: var(--inv-accent); }
    .inv-parties { display: grid; grid-template-columns: 1fr 1fr; gap: 2rem; margin-bottom: 1.25rem; font-size: .85rem; color: #374151; }
    .inv-section-title { font-size: .72rem; font-weight: 700; color: var(--inv-muted); text-transform: uppercase; letter-spacing: .08em; margin-bottom: .35rem; }
    .inv-party-name { font-size: 1rem; font-weight: 700; color: var(--inv-ink); margin-bottom: .15rem; }
    .inv-table { width: 100%; border-collapse: collapse; }
    .inv-table thead th { background: var(--inv-accent); color: #fff; font-size: .72rem; text-transform: uppercase; letter-spacing: .06em; padding: .6rem .75rem; font-weight: 600; }
    .inv-table td { padding: .7rem .75rem; border-bottom: 1px solid var(--inv-line); vertical-align: top; }
    .inv-table tbody tr:nth-child(even) td { background: #fafbfd; }
    .inv-table td.text-end, .inv-table th.text-end { white-space: nowrap; }
    .inv-col-no { width: 2.5rem; text-align: center; color: var(--inv-muted); }
    .inv-note { display: block; color: var(--inv-muted); font-size: .78rem; }
    .inv-bottom { position: relative; display: flex; justify-content: space-between; gap: 2rem; margin-top: 1.25rem; align-items: flex-start; }
    .inv-pay-info { flex: 1; font-size: .82rem; }
    .inv-pay-info .inv-section-title:not(:first-child) { margin-top: 1rem; }
    .inv-muted { color: var(--inv-muted); }
    .inv-mini { border-collapse: collapse; }
    .inv-mini td { padding: .15rem 1rem .15rem 0; }
    .inv-totals { min-width: 290px; border-collapse: collapse; }
    .inv-totals th { font-weight: 500; color: var(--inv-muted); padding: .4rem .75rem; text-align: left; }
    .inv-totals td { text-align: right; font-weight: 600; padding: .4rem .75rem; white-space: nowrap; }
    .inv-total-grand th, .inv-total-grand td { color: var(--inv-ink); font-weight: 700; border-bottom: 1px solid var(--inv-line); }
    .inv-total-due th, .inv-total-due td { background: var(--inv-accent); color: #fff; font-weight: 700; font-size: 1rem; }
    .inv-total-due.is-zero th, .inv-total-due.is-zero td { background: #ecfdf5; color: #047857; }
    .inv-attachment { margin-top: 1.75rem; padding-top: 1rem; border-top: 1px dashed var(--inv-line); font-size: .85rem; }
    .inv-table-sm td, .inv-table-sm th { padding: .4rem .5rem; border-bottom: 1px solid var(--inv-line); }
    .inv-foot { margin-top: 2rem; padding-top: 1rem; border-top: 1px solid var(--inv-line); font-size: .78rem; color: var(--inv-muted); text-align: center; }
    .inv-thanks { font-weight: 600; color: var(--inv-ink); font-size: .85rem; margin-bottom: .15rem; }
    .inv-stamp { display: inline-block; margin: 1.1rem 0 0 1.5rem; transform: rotate(-10deg); border: 3px solid rgba(4, 120, 87, .55);
        color: rgba(4, 120, 87, .55); font-size: 2.2rem; font-weight: 800; letter-spacing: .2em; padding: .1rem 1rem; border-radius: 8px; pointer-events: none; }
    @media (max-width: 640px) {
        .inv-sheet { padding: 0 1rem 1.5rem; }
        .inv-head, .inv-bottom { flex-direction: column; }
        .inv-title-block { text-align: left; }
        .inv-meta { grid-template-columns: 1fr 1fr; }
        .inv-parties { grid-template-columns: 1fr; gap: 1rem; }
        .inv-totals { width: 100%; min-width: 0; }
    }
    @media print {
        .inv { max-width: none; font-size: 12px; box-shadow: none !important; border: 0 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .inv-sheet { padding: 0 0 1rem; }
        .inv-head, .inv-bottom { flex-direction: row; }
        .inv-title-block { text-align: right; }
        .inv-meta { grid-template-columns: repeat(4, 1fr); }
        .inv-parties { grid-template-columns: 1fr 1fr; }
        .inv-table tr, .inv-totals, .inv-foot { break-inside: avoid; }
    }
</style>
