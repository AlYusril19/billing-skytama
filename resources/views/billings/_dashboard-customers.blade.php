{{--
    Dashboard: jumlah pelanggan, filter per desa (BillingController::dashboard, CustomerStatsService).
    Angka utama = pelanggan aktif (termasuk isolir). Nonaktif/putus tidak dicampur:
    hanya tampil lewat tombol "Nonaktif" tersendiri. Pelanggan arsip tidak dihitung.
--}}
@php
    $sum = $stats['summary'];
    $village = $stats['village'];
    $villageQuery = array_filter(['village' => $village], fn ($v) => $v !== null && $v !== '');
    $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');
    $inactiveVillages = $stats['villages']->where('inactive', '>', 0);
@endphp

<section class="card mb-4" aria-labelledby="dash-customers-title">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h2 id="dash-customers-title" class="h5 card-title mb-0">Pelanggan</h2>
            <small class="text-muted">{{ $village ? 'Desa '.($stats['village_name'] ?? $village) : 'Semua desa' }} · tidak termasuk arsip</small>
        </div>

        {{-- Ganti desa: muat ulang dashboard, periode tagihan yang dipilih tetap. --}}
        <form method="GET" action="{{ route('billings.dashboard') }}" data-auto-submit-form
              class="d-flex align-items-center gap-2" role="search" aria-label="Filter pelanggan per desa">
            @if(request()->has('billing_period_id'))
                <input type="hidden" name="billing_period_id" value="{{ request('billing_period_id') }}">
            @endif
            <label for="dash-village" class="form-label mb-0 small text-muted">Desa</label>
            <select id="dash-village" name="village" class="form-select form-select-sm" style="min-width: 11rem;">
                <option value="">Semua desa</option>
                @foreach($stats['villages'] as $row)
                    <option value="{{ $row['key'] }}" @selected($village === $row['key'])>{{ $row['name'] }}</option>
                @endforeach
            </select>
            <button type="submit" class="visually-hidden">Terapkan filter desa</button>
        </form>
    </div>

    <div class="card-body">
        <div class="row g-3 align-items-stretch">
            {{-- Angka utama: aktif (isolir ikut dihitung). --}}
            <div class="col-sm-6 col-lg-4">
                <a href="{{ route('customers.index', ['status' => 'active'] + $villageQuery) }}"
                   class="d-block h-100 rounded border p-3 text-body text-decoration-none">
                    <span class="d-flex align-items-center gap-2 text-muted small mb-1">
                        <i class="bx bx-group text-primary" aria-hidden="true"></i>Pelanggan aktif
                    </span>
                    <span class="d-block display-6 fw-semibold lh-1 mb-1" data-testid="customers-active">{{ $fmt($sum['active']) }}</span>
                    <small class="text-muted">
                        @if($sum['isolir'] > 0)
                            termasuk <span class="text-warning fw-semibold">{{ $fmt($sum['isolir']) }} isolir</span>
                        @else
                            tidak ada yang isolir
                        @endif
                        <span class="text-primary ms-1">Lihat →</span>
                    </small>
                </a>
            </div>

            <div class="col-sm-6 col-lg-4">
                <a href="{{ route('customers.index', ['status' => 'prospect'] + $villageQuery) }}"
                   class="d-block h-100 rounded border p-3 text-body text-decoration-none">
                    <span class="d-flex align-items-center gap-2 text-muted small mb-1">
                        <i class="bx bx-user-plus text-info" aria-hidden="true"></i>Prospek
                    </span>
                    <span class="d-block h3 fw-semibold mb-1">{{ $fmt($sum['prospect']) }}</span>
                    <small class="text-muted">belum berlangganan <span class="text-primary ms-1">Lihat →</span></small>
                </a>
            </div>

            {{-- Nonaktif di tombol tersendiri, rinciannya dibuka di bawah. --}}
            <div class="col-lg-4 d-flex flex-column justify-content-center gap-2">
                <button type="button" class="btn btn-outline-secondary d-flex justify-content-between align-items-center"
                        data-bs-toggle="collapse" data-bs-target="#dash-inactive" aria-expanded="false" aria-controls="dash-inactive">
                    <span><i class="bx bx-user-x me-1" aria-hidden="true"></i>Nonaktif / putus</span>
                    <span class="badge bg-secondary ms-2">{{ $fmt($sum['inactive']) }}</span>
                </button>
                <small class="text-muted">Tidak dihitung di angka aktif.</small>
            </div>
        </div>

        <div class="collapse mt-3" id="dash-inactive">
            <div class="rounded bg-lighter p-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <h3 class="h6 mb-0">Pelanggan nonaktif {{ $village ? 'di desa ini' : 'per desa' }}</h3>
                    <a href="{{ route('customers.index', ['status' => 'inactive'] + $villageQuery) }}" class="btn btn-sm btn-secondary">
                        Lihat daftar nonaktif ({{ $fmt($sum['inactive']) }})
                    </a>
                </div>
                @if(! $village)
                    @if($inactiveVillages->isEmpty())
                        <p class="text-muted small mb-0">Tidak ada pelanggan nonaktif.</p>
                    @else
                        <ul class="list-unstyled row row-cols-2 row-cols-md-3 row-cols-xl-4 g-2 mb-0 small">
                            @foreach($inactiveVillages as $row)
                                <li class="col">
                                    <a href="{{ route('customers.index', ['status' => 'inactive', 'village' => $row['key']]) }}"
                                       class="d-flex justify-content-between gap-2 rounded bg-white border px-2 py-1 text-body">
                                        <span class="text-truncate">{{ $row['name'] }}</span>
                                        <strong>{{ $fmt($row['inactive']) }}</strong>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @endif
            </div>
        </div>

        {{-- Rincian aktif per desa (hanya saat semua desa). --}}
        @if(! $village && $stats['villages']->isNotEmpty())
            <h3 class="h6 mt-4 mb-2">Pelanggan aktif per desa</h3>
            <div class="table-responsive" style="max-height: 22rem;">
                <table class="table table-sm table-hover mb-0">
                    <caption class="visually-hidden">Jumlah pelanggan aktif per desa</caption>
                    <thead class="sticky-top bg-white">
                        <tr>
                            <th scope="col">Desa</th>
                            <th scope="col" class="text-end">Aktif</th>
                            <th scope="col" class="text-end">Isolir</th>
                            <th scope="col" class="text-end">Prospek</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($stats['villages'] as $row)
                            <tr>
                                <td>
                                    <a href="{{ route('billings.dashboard', ['village' => $row['key']] + $periodQuery) }}">{{ $row['name'] }}</a>
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('customers.index', ['status' => 'active', 'village' => $row['key']]) }}" class="fw-semibold">
                                        {{ $fmt($row['active']) }}<span class="visually-hidden"> pelanggan aktif di {{ $row['name'] }}</span>
                                    </a>
                                </td>
                                <td class="text-end {{ $row['isolir'] > 0 ? 'text-warning' : 'text-muted' }}">{{ $fmt($row['isolir']) }}</td>
                                <td class="text-end text-muted">{{ $fmt($row['prospect']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="fw-semibold">
                            <th scope="row">Total</th>
                            <td class="text-end">{{ $fmt($sum['active']) }}</td>
                            <td class="text-end">{{ $fmt($sum['isolir']) }}</td>
                            <td class="text-end">{{ $fmt($sum['prospect']) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </div>
</section>
