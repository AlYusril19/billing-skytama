@extends('layouts.app')

@section('title', 'Mitra '.$service->customer->name)

@php
    $statusLabels = ['active' => 'Aktif', 'suspended' => 'Suspend', 'terminated' => 'Putus', 'pending' => 'Pending'];
    $invoiceColors = ['paid' => 'success', 'unpaid' => 'warning', 'cancelled' => 'secondary'];
    $invoiceLabels = ['paid' => 'Lunas', 'unpaid' => 'Belum lunas', 'cancelled' => 'Dibatalkan'];
    $shareColors = ['pending' => 'warning', 'paid' => 'success', 'cancelled' => 'secondary'];
    $percent = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',').'%';
    $state = $service->connection?->ipMonitorState() ?? 'not_monitored';
    $states = \App\Services\Network\ClientMonitoringService::STATES;
@endphp

@section('content')

<x-page-header :title="$service->customer->name"
               :subtitle="'Mitra Reseller · '.$service->customer->customer_code.' · '.$service->service_number.' · '.($statusLabels[$service->status] ?? $service->status)">
    <x-slot:actions>
        <x-button.cancel :href="route('mitras.index')">Daftar Mitra</x-button.cancel>
        @can('network.mapping')
            <a href="{{ route('network.dedicated.edit', $service) }}" class="btn btn-outline-primary"><i class="bx bx-pulse me-1"></i>Monitoring IP</a>
        @endcan
        @can('mitras.manage')
            <x-button.edit :href="route('mitras.edit', $service)">Ubah Data & Tarif</x-button.edit>
        @endcan
    </x-slot:actions>
</x-page-header>

@if($takedowns->isNotEmpty())
    <div class="alert alert-warning" role="status">
        <p class="fw-semibold mb-2">Permintaan take down invoice menunggu persetujuan superadmin / owner</p>
        @foreach($takedowns as $takedown)
            <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                <div class="flex-grow-1">
                    {{ $takedown->invoice_numbers }} (@rupiah($takedown->total_amount)) — {{ $takedown->reason }}
                    <small class="d-block text-muted">diajukan {{ $takedown->requester?->name ?? '-' }}, {{ $takedown->created_at->format('d/m/Y H:i') }}</small>
                </div>
                @if($canApprove)
                    <form action="{{ route('mitras.takedowns.approve', $takedown) }}" method="POST"
                          onsubmit="return confirm('Batalkan invoice {{ $takedown->invoice_numbers }}?')">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-danger">Setujui take down</button>
                    </form>
                    <form action="{{ route('mitras.takedowns.reject', $takedown) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-secondary">Tolak</button>
                    </form>
                @endif
            </div>
        @endforeach
    </div>
@endif

@can('mitras.manage')
<x-card :title="'Bandwidth '.$plan['month']->translatedFormat('F Y')" class="mb-4"
        subtitle="Bulan berikutnya yang belum ber-invoice. Lanjutkan hitungan sebelumnya, atau catat upgrade / perubahan harga mulai tanggal tertentu.">
    <div class="row g-4">
        <div class="col-lg-6">
            <p class="fw-semibold mb-1">Tagihan internet bila tidak diubah</p>
            <table class="table table-sm mb-3">
                <tbody>
                    @forelse($plan['lines'] as $line)
                        <tr><td>{{ $line['description'] }}
                                <small class="text-muted d-block">{{ $line['bandwidth_down'] }} Mbps × Rp {{ number_format($line['price_per_mbps'], 0, ',', '.') }} × {{ $line['days'] }} hari</small></td>
                            <td class="text-end">@rupiah($line['amount'])</td></tr>
                    @empty
                        <tr><td class="text-muted">Belum ada bandwidth berlaku di bulan ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
            @if($plan['confirmed'])
                <p class="small text-success mb-0"><i class="bx bx-check-circle me-1"></i>Bandwidth bulan ini sudah dicatat di riwayat.</p>
            @elseif($plan['last'])
                <form action="{{ route('mitras.bandwidth.carry-over', $service) }}" method="POST">
                    @csrf
                    <button type="submit" class="btn btn-outline-primary btn-sm">
                        Pakai hitungan sebelumnya ({{ $plan['last']->bandwidth_down }} Mbps @ Rp {{ number_format((float) $plan['last']->price_per_mbps, 0, ',', '.') }})
                    </button>
                </form>
                <p class="form-text mb-0">Tanpa klik pun bandwidth terakhir tetap dipakai; tombol ini mencatatnya di riwayat mulai tanggal 1.</p>
            @endif
        </div>
        <div class="col-lg-6">
            <form action="{{ route('mitras.bandwidth.store', $service) }}" method="POST" novalidate>
                @csrf
                <p class="fw-semibold mb-1">Ada upgrade / perubahan harga?</p>
                <div class="row">
                    <div class="col-md-6">
                        <x-form.input type="date" name="effective_date" label="Berlaku Mulai" required
                                      :value="old('effective_date', $plan['month']->toDateString())" />
                    </div>
                    <div class="col-md-6">
                        <x-form.input type="number" name="price_per_mbps" label="Harga / Mbps (Rp)" min="0" step="1" required
                                      :value="old('price_per_mbps', $plan['last'] ? (float) $plan['last']->price_per_mbps : (float) $service->price_per_mbps)" />
                    </div>
                    <div class="col-md-6">
                        <x-form.input type="number" name="bandwidth_down" label="Download (Mbps)" min="1" required
                                      :value="old('bandwidth_down', $plan['last']->bandwidth_down ?? $service->bandwidth_down)" />
                    </div>
                    <div class="col-md-6">
                        <x-form.input type="number" name="bandwidth_up" label="Upload (Mbps)" min="1"
                                      :value="old('bandwidth_up', $plan['last']->bandwidth_up ?? $service->bandwidth_up)" />
                    </div>
                    <div class="col-12">
                        <x-form.input name="notes" label="Keterangan" maxlength="255" placeholder="mis. Upgrade 350 Mbps, harga baru" />
                    </div>
                </div>
                <div class="d-flex justify-content-end">
                    <x-button.save>Catat Perubahan</x-button.save>
                </div>
            </form>
        </div>
    </div>
</x-card>
@endcan

<div class="row g-4 mb-4">
    <div class="col-lg-5">
        <x-card title="Data & tarif mitra" subtitle="Tarif dipakai untuk setiap invoice bulanan mitra ini.">
            <dl class="row mb-3">
                <dt class="col-6">PIC / kontak</dt>
                <dd class="col-6">{{ $service->customer->pic ?: '-' }}
                    @if($service->customer->phone)<small class="text-muted d-block">{{ $service->customer->phone }}</small>@endif</dd>
                <dt class="col-6">Bandwidth</dt><dd class="col-6">{{ $service->bandwidthLabel() ?? '-' }}</dd>
                <dt class="col-6">Harga internet</dt>
                <dd class="col-6">Rp {{ number_format((float) $service->price_per_mbps, 0, ',', '.') }} / Mbps / bulan
                    <small class="text-muted d-block">= Rp {{ number_format((float) $service->price_per_mbps * (int) $service->bandwidth_down, 0, ',', '.') }} sebulan penuh</small></dd>
                <dt class="col-6">Cashback</dt>
                <dd class="col-6">tagihan pokok − tagihan internet
                    <small class="text-muted d-block">{{ $service->cashback_payout_day ? 'cair tanggal '.$service->cashback_payout_day : 'cair saat lunas' }}</small></dd>
                <dt class="col-6">Monitoring IP</dt>
                <dd class="col-6">{{ $service->connection?->ip_address ?? '-' }}
                    <small class="text-muted d-block">{{ $states[$state] ?? $state }} · prioritas tinggi</small></dd>
            </dl>
            <table class="table table-sm mb-0">
                <thead><tr><th scope="col">Komponen</th><th scope="col">Tarif</th><th scope="col">Dasar</th></tr></thead>
                <tbody>
                    <tr><td>Pokok tagihan</td><td colspan="2" class="text-muted">diisi tiap bulan; komponen di bawah dihitung dari pokok dan masuk tagihan internet</td></tr>
                    @forelse($components as $c)
                        <tr>
                            <td>{{ $c['name'] }}</td>
                            <td>{{ $c['type'] === 'fixed' ? 'Rp '.number_format($c['value'], 0, ',', '.') : $percent($c['value']) }}</td>
                            <td class="small text-muted">{{ \App\Services\CustomerService\DedicatedPricing::basisLabel($c, $components) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-muted">Tanpa komponen (invoice = harga pokok).</td></tr>
                    @endforelse
                </tbody>
            </table>
        </x-card>

        <x-card title="Riwayat bandwidth" subtitle="Dasar tagihan internet; perubahan di tengah bulan dihitung prorata per hari. Baris di bulan yang sudah ber-invoice terkunci." class="mt-4">
            <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead><tr><th scope="col">Berlaku</th><th scope="col">Bandwidth</th><th scope="col" class="text-end">Harga / Mbps</th><th scope="col">Keterangan</th><th scope="col"><span class="visually-hidden">Aksi</span></th></tr></thead>
                <tbody>
                    @forelse($service->bandwidthChanges->sortByDesc('effective_date') as $change)
                        @php
                            $canEdit = ($editable[$change->id] ?? false) && auth()->user()?->can('mitras.manage');
                        @endphp
                        <tr>
                            <td class="text-nowrap">{{ $change->effective_date->format('d/m/Y') }}</td>
                            <td class="text-nowrap">{{ $change->bandwidth_down }}{{ $change->bandwidth_up && $change->bandwidth_up !== $change->bandwidth_down ? '/'.$change->bandwidth_up : '' }} Mbps</td>
                            <td class="text-end text-nowrap">@rupiah($change->price_per_mbps)</td>
                            <td class="small">{{ $change->notes ?? '-' }}
                                @if($change->creator)<small class="text-muted d-block">{{ $change->creator->name }}</small>@endif</td>
                            <td class="text-end">
                                @if(! ($editable[$change->id] ?? false))
                                    <span class="badge bg-label-secondary" title="Bulan ini sudah punya invoice; take down invoice dulu bila salah">Terkunci</span>
                                @elseif($canEdit)
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse"
                                            data-bs-target="#bw-edit-{{ $change->id }}" aria-expanded="false" aria-controls="bw-edit-{{ $change->id }}">Ubah</button>
                                @endif
                            </td>
                        </tr>
                        @if($canEdit)
                            {{-- Form ubah di baris sendiri selebar tabel (tidak menumpuk di kolom aksi). --}}
                            <tr class="collapse" id="bw-edit-{{ $change->id }}">
                                <td colspan="5" class="bg-lighter">
                                    <form action="{{ route('mitras.bandwidth.update', [$service, $change]) }}" method="POST" class="py-2">
                                        @csrf
                                        @method('PUT')
                                        <div class="row g-2">
                                            <div class="col-sm-6">
                                                <label class="form-label small" for="bw-date-{{ $change->id }}">Berlaku mulai</label>
                                                <input type="date" required id="bw-date-{{ $change->id }}" name="effective_date" class="form-control form-control-sm" value="{{ $change->effective_date->toDateString() }}">
                                            </div>
                                            <div class="col-sm-6">
                                                <label class="form-label small" for="bw-price-{{ $change->id }}">Harga / Mbps (Rp)</label>
                                                <input type="number" min="0" step="1" required id="bw-price-{{ $change->id }}" name="price_per_mbps" class="form-control form-control-sm" value="{{ (float) $change->price_per_mbps }}">
                                            </div>
                                            <div class="col-6">
                                                <label class="form-label small" for="bw-down-{{ $change->id }}">Download (Mbps)</label>
                                                <input type="number" min="1" required id="bw-down-{{ $change->id }}" name="bandwidth_down" class="form-control form-control-sm" value="{{ $change->bandwidth_down }}">
                                            </div>
                                            <div class="col-6">
                                                <label class="form-label small" for="bw-up-{{ $change->id }}">Upload (Mbps)</label>
                                                <input type="number" min="1" id="bw-up-{{ $change->id }}" name="bandwidth_up" class="form-control form-control-sm" value="{{ $change->bandwidth_up }}">
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label small" for="bw-notes-{{ $change->id }}">Keterangan</label>
                                                <input type="text" maxlength="255" id="bw-notes-{{ $change->id }}" name="notes" class="form-control form-control-sm" value="{{ $change->notes }}">
                                            </div>
                                        </div>
                                        <div class="d-flex flex-wrap gap-2 mt-2">
                                            <button type="submit" class="btn btn-sm btn-primary">Simpan</button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#bw-edit-{{ $change->id }}">Batal</button>
                                            @if($service->bandwidthChanges->count() > 1)
                                                <button type="submit" form="bw-delete-{{ $change->id }}" class="btn btn-sm btn-outline-danger ms-auto">Hapus baris</button>
                                            @endif
                                        </div>
                                    </form>
                                    @if($service->bandwidthChanges->count() > 1)
                                        <form id="bw-delete-{{ $change->id }}" action="{{ route('mitras.bandwidth.destroy', [$service, $change]) }}" method="POST" class="d-none"
                                              onsubmit="return confirm('Hapus baris riwayat bandwidth {{ $change->effective_date->format('d/m/Y') }}?')">
                                            @csrf
                                            @method('DELETE')
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr><td colspan="5" class="text-muted">Belum ada riwayat; tagihan internet kosong sampai bandwidth dicatat.</td></tr>
                    @endforelse
                </tbody>
            </table>
            </div>
        </x-card>
    </div>

    <div class="col-lg-7">
        @can('mitras.manage')
        <form action="{{ route('mitras.invoices.store', $service) }}" method="POST" novalidate>
            @csrf
            <x-card title="Buat invoice bulanan" subtitle="Bayar di akhir: pemakaian satu bulan dihitung setelah bulan itu selesai dan ditagih di bulan berikutnya. Invoice 1 (ditagih ke mitra) = pokok + biaya admin & BHP USO. Invoice 2 = rincian tagihan internet, hanya informasi. Cashback = invoice 1 − invoice 2.">
                @if($errors->any())
                    <div class="alert alert-danger" role="alert">
                        <ul class="mb-0 ps-3">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif
                <div class="row">
                    <div class="col-md-4">
                        <x-form.input type="month" name="period" label="Bulan Pemakaian" :value="$nextPeriod" required
                                      :max="now()->subMonthNoOverflow()->format('Y-m')" help="Ditagih di bulan berikutnya." />
                    </div>
                    <div class="col-md-8">
                        <x-form.input type="number" name="base_price" label="Pokok Tagihan (Rp)" min="0" step="1" required id="mitra-base"
                                      placeholder="mis. 10000000" help="Tanpa prorata; dasar biaya admin & BHP USO." />
                    </div>
                    <div class="col-md-4">
                        <x-form.input type="number" name="sla_downtime_hours" label="Jam Gangguan (SLA)" min="0" max="744" step="0.01"
                                      id="mitra-downtime" value="0"
                                      help="Total jam koneksi mitra terganggu bulan itu. Memotong rincian tagihan internet (menambah cashback)." />
                        <div class="form-text mt-n2 mb-3" aria-live="polite">
                            <span id="mitra-downtime-hint">Saran dari monitoring IP: {{ rtrim(rtrim(number_format($suggestedDowntime, 2, ',', '.'), '0'), ',') }} jam.</span>
                            <button type="button" class="btn btn-link btn-sm p-0 align-baseline" id="mitra-downtime-use" data-hours="{{ $suggestedDowntime }}">Pakai saran</button>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <x-form.input type="date" name="due_date" label="Jatuh Tempo" help="Kosong = aturan jatuh tempo biasa." />
                    </div>
                    <div class="col-md-4">
                        <x-form.input name="notes" label="Keterangan" maxlength="150" placeholder="mis. Penjualan November" />
                    </div>
                </div>

                <div aria-live="polite" id="mitra-preview">
                    <table class="table table-sm mb-3">
                        <caption class="caption-top fw-semibold text-body pb-1">Invoice 1 — tagihan ke mitra (dibayar)</caption>
                        <tbody class="js-invoice-rows"><tr><td colspan="2" class="text-muted">Memuat…</td></tr></tbody>
                        <tfoot><tr class="fw-semibold"><td>Total tagihan</td><td class="text-end js-invoice-total">-</td></tr></tfoot>
                    </table>
                    <table class="table table-sm mb-3">
                        <caption class="caption-top fw-semibold text-body pb-1">Invoice 2 — rincian tagihan internet (informasi, tidak ditagih)</caption>
                        <tbody class="js-internet-rows"><tr><td colspan="2" class="text-muted">Memuat…</td></tr></tbody>
                        <tfoot><tr class="fw-semibold"><td>Total tagihan internet</td><td class="text-end js-internet-total">-</td></tr></tfoot>
                    </table>
                    <table class="table table-sm mb-3">
                        <caption class="caption-top fw-semibold text-body pb-1">Perkiraan cashback (dicairkan setelah invoice 1 lunas)</caption>
                        <tfoot><tr class="fw-semibold"><td>Cashback = invoice 1 − invoice 2</td><td class="text-end js-cashback">-</td></tr></tfoot>
                    </table>
                </div>

                <div class="d-flex justify-content-end">
                    <x-button.save>Buat Invoice</x-button.save>
                </div>
            </x-card>
        </form>
        @endcan
    </div>
</div>

@if($confirmations->isNotEmpty())
<x-card title="Konfirmasi pembayaran dari mitra" id="konfirmasi-bayar" class="mb-4"
        subtitle="Mitra mengirim bukti transfer dari portalnya. Cek mutasi rekening tujuan, lalu Terima (dicatat sebagai pembayaran transfer) atau Tolak dengan alasan.">
    @include('mitras._confirmations', ['showMitra' => false])
</x-card>
@endif

<x-card title="Invoice mitra" subtitle="Satu tagihan per bulan pemakaian (pokok + admin + BHP USO). Rincian tagihan internet hanya informasi; cashback = tagihan − rincian internet." class="mb-4">
    <x-table>
        <caption class="visually-hidden">Invoice mitra</caption>
        <thead>
            <tr>
                <th scope="col">Invoice</th>
                <th scope="col">Pemakaian</th>
                <th scope="col">Rincian</th>
                <th scope="col" class="text-end">Total</th>
                <th scope="col" class="text-end">Cashback</th>
                <th scope="col">Status</th>
                <th scope="col"><span class="visually-hidden">Aksi</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse($invoices as $invoice)
                @php
                    $breakdown = $invoice->price_breakdown ?? [];
                @endphp
                <tr>
                    <td>
                        @can('billings.view')
                            <a href="{{ route('billings.show', $invoice) }}" class="fw-semibold">{{ $invoice->invoice_number }}</a>
                        @else
                            <span class="fw-semibold">{{ $invoice->invoice_number }}</span>
                        @endcan
                        <small class="text-muted d-block">jatuh tempo {{ $invoice->due_date?->format('d/m/Y') }}</small>
                        @can('billings.view')
                            <a href="{{ route('comments.show', ['tagihan', $invoice->id]) }}" class="small d-block">
                                <i class="bx bx-message-rounded-dots" aria-hidden="true"></i> Diskusi{{ ($commentCounts[$invoice->id] ?? 0) ? ' ('.$commentCounts[$invoice->id].')' : '' }}</a>
                        @endcan
                    </td>
                    <td class="text-nowrap">{{ $invoice->period_start?->translatedFormat('F Y') }}
                        @if($invoice->billingPeriod)<small class="text-muted d-block">ditagih {{ \Illuminate\Support\Carbon::create($invoice->billingPeriod->year, $invoice->billingPeriod->month, 1)->translatedFormat('F Y') }}</small>@endif</td>
                    <td class="small">
                        @foreach($invoice->mitraInvoiceRows() ?? [] as $row)
                            <span class="d-block">{{ $row['description'] }}: @rupiah($row['amount'])</span>
                        @endforeach
                        @if($invoice->mitraInternetRows() !== null)
                            <details class="mt-1">
                                <summary class="text-muted">Rincian tagihan internet (informasi): @rupiah($invoice->mitraInternetTotal())</summary>
                                @foreach($invoice->mitraInternetRows() as $row)
                                    <span class="d-block">{{ $row['description'] }}: {{ $row['amount'] < 0 ? '−' : '' }}@rupiah(abs($row['amount']))</span>
                                @endforeach
                            </details>
                        @endif
                    </td>
                    <td class="text-end fw-semibold">@rupiah($invoice->total_amount)</td>
                    <td class="text-end">
                        @if(isset($breakdown['cashback']))
                            @rupiah($invoice->mitraCashback())
                        @else
                            -
                        @endif
                    </td>
                    <td><span class="badge bg-label-{{ $invoiceColors[$invoice->status] ?? 'secondary' }}">{{ $invoiceLabels[$invoice->status] ?? $invoice->status }}</span></td>
                    <td class="text-end">
                        @if($invoice->status === 'unpaid' && (float) $invoice->payments_sum_amount <= 0)
                            @can('mitras.manage')
                                <details>
                                    <summary class="btn btn-sm btn-outline-secondary">Ubah nominal</summary>
                                    <form action="{{ route('mitras.invoices.update', [$service, $invoice]) }}" method="POST" class="mt-2 text-start" style="min-width: 220px">
                                        @csrf
                                        @method('PUT')
                                        <p class="small text-muted mb-2">Tagihan, rincian internet, dan cashback dihitung ulang (selama belum ada pembayaran).</p>
                                        <label class="form-label small" for="revise-{{ $invoice->id }}">Pokok tagihan baru (Rp)</label>
                                        <input type="number" min="1" step="1" required id="revise-{{ $invoice->id }}" name="base_price"
                                               class="form-control form-control-sm mb-2" value="{{ (float) ($breakdown['base_price'] ?? 0) }}">
                                        <label class="form-label small" for="revise-sla-{{ $invoice->id }}">Jam gangguan (SLA)</label>
                                        <input type="number" min="0" max="744" step="0.01" id="revise-sla-{{ $invoice->id }}" name="sla_downtime_hours"
                                               class="form-control form-control-sm mb-2" value="{{ (float) ($breakdown['internet']['sla']['downtime_hours'] ?? 0) }}">
                                        <button type="submit" class="btn btn-sm btn-primary">Simpan</button>
                                    </form>
                                </details>
                                @unless($takedowns->contains('billing_period_id', $invoice->billing_period_id))
                                    <details class="mt-1">
                                        <summary class="btn btn-sm btn-outline-danger">Take down</summary>
                                        <form action="{{ route('mitras.invoices.takedown', [$service, $invoice]) }}" method="POST" class="mt-2 text-start" style="min-width: 240px">
                                            @csrf
                                            <p class="small text-muted mb-2">Membatalkan invoice mitra pemakaian {{ $invoice->period_start?->translatedFormat('F Y') }}.
                                                {{ $canApprove ? 'Anda bisa menyetujui, jadi langsung dijalankan.' : 'Perlu persetujuan superadmin / owner.' }}</p>
                                            <label class="form-label small" for="takedown-{{ $invoice->id }}">Alasan</label>
                                            <textarea required minlength="5" maxlength="500" rows="2" id="takedown-{{ $invoice->id }}" name="reason" class="form-control form-control-sm mb-2"
                                                      placeholder="mis. Riwayat bandwidth salah"></textarea>
                                            <button type="submit" class="btn btn-sm btn-danger">{{ $canApprove ? 'Take down sekarang' : 'Ajukan take down' }}</button>
                                        </form>
                                    </details>
                                @else
                                    <span class="badge bg-label-warning d-block mt-1">Take down menunggu</span>
                                @endunless
                            @endcan
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-empty text="Belum ada invoice. Buat invoice bulanan dari form di atas." /></td></tr>
            @endforelse
        </tbody>
    </x-table>
    <div class="mt-3">{{ $invoices->links() }}</div>
</x-card>

<x-card title="Cashback (revenue share)" subtitle="Dibuat otomatis saat invoice mitra bulan itu lunas, dicairkan terpisah pada tanggal cair.">
    <x-table>
        <caption class="visually-hidden">Revenue share mitra</caption>
        <thead><tr><th scope="col">Dokumen</th><th scope="col">Dari invoice</th><th scope="col" class="text-end">Cashback</th><th scope="col">Tanggal cair</th><th scope="col">Status</th></tr></thead>
        <tbody>
            @forelse($shares as $share)
                <tr>
                    <td>
                        @can('revenue-shares.view')
                            <a href="{{ route('revenue-shares.show', $share) }}" class="fw-semibold">{{ $share->number }}</a>
                        @else
                            {{ $share->number }}
                        @endcan
                    </td>
                    <td>{{ $share->invoice_number }}</td>
                    <td class="text-end">@rupiah($share->amount)</td>
                    <td>{{ $share->payout_date->format('d/m/Y') }}</td>
                    <td><span class="badge bg-label-{{ $shareColors[$share->status] ?? 'secondary' }}">{{ $share->statusLabel() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="5"><x-empty text="Belum ada cashback." /></td></tr>
            @endforelse
        </tbody>
    </x-table>
</x-card>

@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const box = document.getElementById('mitra-preview');
    if (!box) { return; }
    const form = box.closest('form');
    const base = document.getElementById('mitra-base');
    const period = form.querySelector('[name="period"]');
    const downtime = document.getElementById('mitra-downtime');
    const hint = document.getElementById('mitra-downtime-hint');
    const useHint = document.getElementById('mitra-downtime-use');
    const url = @json(route('mitras.invoices.preview', $service));
    const rupiah = v => (Number(v) < 0 ? '− ' : '') + 'Rp ' + Math.round(Math.abs(Number(v))).toLocaleString('id-ID');
    const hours = v => Number(v).toLocaleString('id-ID', {maximumFractionDigits: 2});
    let timer = null;

    function cell(text, cls) {
        const td = document.createElement('td');
        td.textContent = text;
        if (cls) { td.className = cls; }
        return td;
    }

    function fill(body, rows, emptyText) {
        body.replaceChildren();
        if (!rows.length) {
            const tr = document.createElement('tr');
            tr.appendChild(cell(emptyText, 'text-muted'));
            tr.firstChild.colSpan = 2;
            body.appendChild(tr);
        }
        rows.forEach(function (r) {
            const tr = document.createElement('tr');
            const td = cell(r[0]);
            if (r[1]) { const s = document.createElement('small'); s.className = 'text-muted d-block'; s.textContent = r[1]; td.appendChild(s); }
            tr.appendChild(td);
            tr.appendChild(cell(rupiah(r[2]), 'text-end'));
            body.appendChild(tr);
        });
    }

    // Hitungan di server (riwayat bandwidth per tanggal, pembagi prorata, SLA, tarif mitra).
    function load() {
        if (!period.value) { return; }
        const params = new URLSearchParams({period: period.value, base_price: base.value || 0, sla_downtime_hours: downtime.value || 0});
        fetch(url + '?' + params.toString(), {headers: {'Accept': 'application/json'}})
            .then(r => r.ok ? r.json() : Promise.reject(r))
            .then(function (json) {
                const d = json.data, net = d.internet, inv = d.invoice;
                const fee = c => [c.name, (c.type === 'percent' ? hours(c.value) + '% ' : '') + 'dari pokok', c.amount];
                const invoiceRows = [['Pokok tagihan', 'tanpa prorata', inv.base_price]];
                inv.components.forEach(c => invoiceRows.push(fee(c)));
                const internetRows = [];
                net.lines.forEach(l => internetRows.push([l.description, l.bandwidth_down + ' Mbps × ' + rupiah(l.price_per_mbps) + ' × ' + l.days + '/' + net.prorate_days + ' hari', l.amount]));
                if (net.sla.deduction > 0) { internetRows.push(['Potongan SLA (gangguan ' + hours(net.sla.downtime_hours) + ' jam)', '', -net.sla.deduction]); }
                net.components.forEach(c => internetRows.push(fee(c)));
                fill(box.querySelector('.js-invoice-rows'), invoiceRows, '');
                fill(box.querySelector('.js-internet-rows'), internetRows, 'Belum ada bandwidth berlaku di bulan ini.');
                box.querySelector('.js-invoice-total').textContent = rupiah(inv.total);
                box.querySelector('.js-internet-total').textContent = rupiah(net.total);
                box.querySelector('.js-cashback').textContent = rupiah(d.cashback.amount);
                hint.textContent = 'Saran dari monitoring IP: ' + hours(d.suggested_downtime_hours) + ' jam.';
                useHint.dataset.hours = d.suggested_downtime_hours;
            })
            .catch(function () { box.querySelector('.js-cashback').textContent = '-'; });
    }
    const schedule = () => { clearTimeout(timer); timer = setTimeout(load, 300); };
    [base, downtime].forEach(el => el.addEventListener('input', schedule));
    period.addEventListener('change', schedule);
    useHint.addEventListener('click', function () { downtime.value = useHint.dataset.hours || 0; load(); });
    load();
});
</script>
@endpush
