{{-- Isi invoice, dipakai admin (billings.invoice) & portal pelanggan (portal.billings.invoice). --}}
<div class="card">

    <div class="card-body p-5">

        {{-- Header --}}
        <div class="row mb-5">

            <div class="col-md-6">
                @if($companyLogo)

                    <div class="mb-3">

                        {{-- <img
                            src="{{ asset($companyLogo) }}"
                            alt="{{ $companyName }}"
                            style="max-height: 70px; max-width: 220px;"> --}}
                        <img
                            src="{{ \Illuminate\Support\Str::startsWith($companyLogo, ['http://', 'https://']) ? $companyLogo : asset('storage/'.$companyLogo) }}"
                            alt="{{ $companyName }}"
                            style="max-height: 70px; max-width: 220px;">

                    </div>

                @endif

                <h3 class="mb-1">
                    {{ $companyName }}
                </h3>

                <div class="text-muted mb-2">
                    {{ $companyShortName }}
                </div>

                @if($companyAddress)
                    <div class="small">
                        {{ $companyAddress }}
                    </div>
                @endif

                @if($companyPhone)
                    <div class="small">
                        Telp: {{ $companyPhone }}
                    </div>
                @endif

                @if($companyEmail)
                    <div class="small">
                        Email: {{ $companyEmail }}
                    </div>
                @endif

            </div>

            <div class="col-md-6 text-md-end">

                <h4 class="mb-1">
                    {{ $billing->invoice_number }}
                </h4>

                <div>
                    Tanggal Billing:
                    {{ $billing->billingPeriod->billing_date->format('d-m-Y') }}
                </div>

            </div>

        </div>

        <hr>

        {{-- Customer --}}
        <div class="row my-4">

            <div class="col-md-6">

                <div class="text-muted mb-1">
                    Ditagihkan Kepada
                </div>

                <h5>
                    <x-customer-name :customer="$billing->customer" :name="$billing->customer_name" />
                </h5>

                <div>
                    Layanan:
                    {{ $billing->service_number }}
                </div>

            </div>

            <div class="col-md-6 text-md-end">

                <div class="text-muted mb-1">
                    Periode
                </div>

                <h5>
                    {{ $billing->billingPeriod->code }}
                </h5>

                <div>
                    Jatuh Tempo:
                    {{ $billing->due_date->format('d-m-Y') }}
                </div>

            </div>

        </div>

        {{-- Detail --}}
        <div class="table-responsive">

            <table class="table table-bordered">

                <thead>

                    <tr>

                        <th>
                            Deskripsi
                        </th>

                        <th class="text-end">
                            Nominal
                        </th>

                    </tr>

                </thead>

                <tbody>

                    @if($mitraRows = $billing->mitraInvoiceRows())
                        {{-- Invoice mitra reseller: baris bandwidth prorata / biaya admin & BHP USO / pokok tagihan. --}}
                        @foreach($mitraRows as $row)
                            <tr>
                                <td>
                                    {{ $row['description'] }}
                                    @if($row['note'])<small class="text-muted d-block">{{ $row['note'] }}</small>@endif
                                </td>
                                <td class="text-end">{{ $row['amount'] < 0 ? '- ' : '' }}Rp {{ number_format(abs($row['amount']), 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    @else

                    <tr>

                        <td>
                            Paket {{ $billing->package_name }}
                            @if($billing->price_breakdown)
                                {{-- Dedicated / mitra: rincian harga bulanan kesepakatan. --}}
                                <small class="text-muted d-block">
                                    Harga pokok Rp {{ number_format((float) $billing->price_breakdown['base_price'], 0, ',', '.') }}@if($billing->price_breakdown['bandwidth_down'] ?? null) ({{ $billing->price_breakdown['bandwidth_down'] }}/{{ $billing->price_breakdown['bandwidth_up'] ?? $billing->price_breakdown['bandwidth_down'] }} Mbps)@endif
                                    @foreach($billing->price_breakdown['components'] ?? [] as $component)
                                        + {{ $component['name'] }}@if(($component['type'] ?? '') === 'percent') {{ rtrim(rtrim(number_format((float) $component['value'], 4, ',', '.'), '0'), ',') }}%@endif Rp {{ number_format((float) ($component['amount'] ?? 0), 0, ',', '.') }}
                                    @endforeach
                                    = Rp {{ number_format((float) $billing->price_breakdown['total'], 0, ',', '.') }}/bulan
                                </small>
                            @endif
                            @if($billing->period_start && $billing->period_end)
                                <small class="text-muted d-block">
                                    {{ $billing->isPostpaid() ? 'Pemakaian (bayar di akhir)' : 'Masa layanan' }} {{ $billing->period_start->format('d/m/Y') }} – {{ $billing->period_end->format('d/m/Y') }}
                                </small>
                            @endif
                            @if($opening = $billing->openingInfo())
                                <small class="text-muted d-block">
                                    Sisa tagihan dari pembukuan lama: Rp {{ number_format($opening['original_amount'], 0, ',', '.') }}@if($opening['paid_before_cutover'] > 0), sudah dibayar Rp {{ number_format($opening['paid_before_cutover'], 0, ',', '.') }}@endif
                                </small>
                            @endif
                            @if($billing->priceChangePieces())
                                @foreach($billing->priceChangePieces() as $piece)
                                    <small class="text-muted d-block">
                                        {{ \Carbon\Carbon::parse($piece['start'])->format('d/m/Y') }} – {{ \Carbon\Carbon::parse($piece['end'])->format('d/m/Y') }}:
                                        {{ $piece['days'] }} dari {{ $billing->period_days }} hari × Rp {{ number_format($piece['price'], 0, ',', '.') }}/bulan
                                    </small>
                                @endforeach
                            @elseif($billing->isProrated())
                                <small class="text-muted d-block">
                                    Prorata {{ $billing->billed_days }} dari {{ $billing->period_days }} hari
                                    (@foreach($billing->prorate_snapshot['segments'] ?? [] as [$from, $to]){{ \Carbon\Carbon::parse($from)->format('d/m/Y') }} – {{ \Carbon\Carbon::parse($to)->format('d/m/Y') }}@if(! $loop->last), @endif @endforeach)
                                    × Rp {{ number_format($billing->monthly_price, 0, ',', '.') }}/bulan
                                </small>
                            @endif
                        </td>

                        <td class="text-end">
                            Rp {{ number_format($billing->subscriptionAmount(), 0, ',', '.') }}
                        </td>

                    </tr>

                    @endif

                    @if($billing->installation_fee > 0)

                        <tr>

                            <td>
                                Biaya Instalasi
                            </td>

                            <td class="text-end">
                                Rp {{ number_format($billing->installation_fee, 0, ',', '.') }}
                            </td>

                        </tr>

                    @endif

                    @if($billing->discount > 0)

                        <tr>

                            <td>
                                Kompensasi / Diskon
                            </td>

                            <td class="text-end">
                                - Rp {{ number_format($billing->discount, 0, ',', '.') }}
                            </td>

                        </tr>

                    @endif

                    @if($billing->tax > 0)

                        <tr>

                            <td>
                                Pajak
                            </td>

                            <td class="text-end">
                                Rp {{ number_format($billing->tax, 0, ',', '.') }}
                            </td>

                        </tr>

                    @endif

                    <tr>

                        <th>
                            Total
                        </th>

                        <th class="text-end">
                            Rp {{ number_format($billing->total_amount, 0, ',', '.') }}
                        </th>

                    </tr>

                </tbody>

            </table>

            @if($internetRows = $billing->mitraInternetRows())
                {{-- Invoice mitra: lampiran rincian tagihan internet (invoice 2), hanya informasi, bukan tagihan. --}}
                <p class="fw-semibold mt-4 mb-1">Rincian Tagihan Internet (informasi, lampiran {{ $billing->invoice_number }})</p>
                <p class="small text-muted mb-2">Tidak perlu dibayar. Selisih total tagihan dengan rincian ini dikembalikan ke mitra sebagai cashback.</p>
                <table class="table table-sm">
                    <tbody>
                        @foreach($internetRows as $row)
                            <tr>
                                <td>
                                    {{ $row['description'] }}
                                    @if($row['note'])<small class="text-muted d-block">{{ $row['note'] }}</small>@endif
                                </td>
                                <td class="text-end">{{ $row['amount'] < 0 ? '- ' : '' }}Rp {{ number_format(abs($row['amount']), 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="fw-semibold"><td>Total tagihan internet</td><td class="text-end">Rp {{ number_format($billing->mitraInternetTotal(), 0, ',', '.') }}</td></tr>
                        <tr class="fw-semibold"><td>Cashback (total tagihan − tagihan internet)</td><td class="text-end">Rp {{ number_format($billing->mitraCashback(), 0, ',', '.') }}</td></tr>
                    </tfoot>
                </table>
            @endif

        </div>

        {{-- Payment Summary --}}
        <div class="row mt-4">

            <div class="col-md-6">

                <div class="text-muted">
                    Total Dibayar
                </div>

                <div class="fw-bold">
                    Rp {{ number_format($totalPaid, 0, ',', '.') }}
                </div>

            </div>

            <div class="col-md-6 text-md-end">

                <div class="text-muted">
                    Sisa Tagihan
                </div>

                <div class="fw-bold">
                    Rp {{ number_format($remainingAmount, 0, ',', '.') }}
                </div>

            </div>

        </div>

        <div class="mt-4">

            @if($billing->status === 'paid')

                <span class="badge bg-success fs-6">
                    LUNAS
                </span>

            @elseif($billing->status === 'cancelled')

                <span class="badge bg-dark fs-6">
                    CANCELLED
                </span>

            @elseif($billing->isOverdue())

                <span class="badge bg-danger fs-6">
                    OVERDUE
                </span>

            @else

                <span class="badge bg-warning text-dark fs-6">
                    BELUM LUNAS
                </span>

            @endif

        </div>

        <hr class="my-5">

        <div class="text-muted small">
            Invoice ini dibuat berdasarkan data billing pada sistem.
        </div>

    </div>

</div>
