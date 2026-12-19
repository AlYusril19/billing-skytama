{{--
    Dashboard: jumlah pelanggan, filter per desa (BillingController::dashboard, CustomerStatsService).
    Angka utama = pelanggan aktif (termasuk isolir). Nonaktif/putus tidak dicampur:
    hanya tampil lewat tombol "Nonaktif / putus" tersendiri. Pelanggan arsip tidak dihitung.
    Daftar desa berupa batang perbandingan yang bisa dicari & diurutkan (tanpa muat ulang).
--}}
@php
    $sum = $stats['summary'];
    $village = $stats['village'];
    $villages = $stats['villages'];
    $villageQuery = array_filter(['village' => $village], fn ($v) => $v !== null && $v !== '');
    $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');
    $pct = fn ($part, $whole) => $whole > 0 ? $part / $whole * 100 : 0;

    $allActive = (int) $villages->sum('active');
    $maxActive = max(1, (int) $villages->max('active'));
    $ranked = $villages->sortByDesc('active')->values();
    $rank = $village ? $ranked->search(fn ($r) => $r['key'] === $village) : false;
    $normal = max(0, $sum['active'] - $sum['isolir']);
    $inactiveVillages = $villages->where('inactive', '>', 0)->sortByDesc('inactive');
@endphp

@push('styles')
<style>
    .dash-cust-hero { font-size: clamp(2.5rem, 2rem + 2vw, 3.25rem); font-weight: 600; line-height: 1; letter-spacing: -.02em; }
    .dash-cust-bar { height: .5rem; border-radius: 1rem; background: rgba(var(--bs-secondary-rgb), .12); overflow: hidden; display: flex; }
    .dash-cust-bar > span { display: block; height: 100%; }
    .dash-cust-bar > span + span { margin-left: 2px; }
    .dash-village-list { position: relative; max-height: 25rem; overflow-y: auto; scrollbar-width: thin; }
    .dash-village { padding: .625rem .75rem; border-radius: .5rem; }
    .dash-village:hover { background: rgba(var(--bs-primary-rgb), .05); }
    .dash-village.is-current { background: rgba(var(--bs-primary-rgb), .1); box-shadow: inset 3px 0 0 rgb(var(--bs-primary-rgb)); }
    .dash-village .dash-cust-bar { height: .375rem; }
    .dash-village-rank { width: 1.75rem; flex-shrink: 0; font-variant-numeric: tabular-nums; }
    .dash-cust-num { font-variant-numeric: tabular-nums; }
    a.dash-cust-hero { color: #566a7f; }
    a.dash-cust-hero:hover { color: rgb(var(--bs-primary-rgb)); }
    .dash-village-name { font-weight: 500; }
    .dash-village-bar { margin-left: 2.25rem; }
    .dash-village .badge, .dash-cust-tile small { text-transform: none; }
    .dash-cust-tile { color: #697a8d; }
</style>
@endpush

<section class="card mb-4" aria-labelledby="dash-customers-title">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 pb-0">
        <div>
            <h2 id="dash-customers-title" class="h5 card-title mb-0">Pelanggan</h2>
            <small class="text-muted">{{ $village ? 'Desa '.($stats['village_name'] ?? $village) : 'Semua desa' }}, tidak termasuk pelanggan arsip</small>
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
                @foreach($villages as $row)
                    <option value="{{ $row['key'] }}" @selected($village === $row['key'])>{{ $row['name'] }}</option>
                @endforeach
            </select>
            <button type="submit" class="visually-hidden">Terapkan filter desa</button>
            @if($village)
                <a href="{{ route('billings.dashboard', $periodQuery) }}" class="btn btn-sm btn-icon btn-outline-secondary" title="Tampilkan semua desa">
                    <i class="bx bx-x" aria-hidden="true"></i><span class="visually-hidden">Tampilkan semua desa</span>
                </a>
            @endif
        </form>
    </div>

    <div class="card-body pt-4">
        <div class="row g-4">
            {{-- Kiri: angka utama --}}
            <div class="col-lg-5">
                <p class="text-muted mb-1">Pelanggan aktif</p>
                <div class="d-flex align-items-end gap-3 mb-3">
                    <a href="{{ route('customers.index', ['status' => 'active'] + $villageQuery) }}"
                       class="dash-cust-hero" data-testid="customers-active">{{ $fmt($sum['active']) }}</a>
                    @if($village && $allActive > 0)
                        <span class="text-muted small pb-1">
                            {{ number_format($pct($sum['active'], $allActive), 1, ',', '.') }}% dari {{ $fmt($allActive) }} pelanggan aktif
                            @if($rank !== false)<br>peringkat {{ $rank + 1 }} dari {{ $villages->count() }} desa @endif
                        </span>
                    @endif
                </div>

                <div class="dash-cust-bar mb-2" role="img"
                     aria-label="{{ $fmt($normal) }} berlangganan normal, {{ $fmt($sum['isolir']) }} isolir">
                    <span class="bg-primary" style="width: {{ $pct($normal, max(1, $sum['active'])) }}%"></span>
                    @if($sum['isolir'] > 0)
                        <span class="bg-warning" style="width: {{ $pct($sum['isolir'], max(1, $sum['active'])) }}%"></span>
                    @endif
                </div>
                <div class="d-flex flex-wrap gap-3 small mb-4">
                    <span><span class="dash-dot bg-primary" aria-hidden="true"></span>{{ $fmt($normal) }} normal</span>
                    <span class="{{ $sum['isolir'] > 0 ? '' : 'text-muted' }}">
                        <span class="dash-dot bg-warning" aria-hidden="true"></span>{{ $fmt($sum['isolir']) }} isolir
                    </span>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <a href="{{ route('customers.index', ['status' => 'prospect'] + $villageQuery) }}" class="d-block rounded bg-label-info dash-cust-tile px-3 py-2 h-100">
                            <span class="d-block h4 mb-0 dash-cust-num text-info">{{ $fmt($sum['prospect']) }}</span>
                            <small>prospek, belum pasang</small>
                        </a>
                    </div>
                    <div class="col-6">
                        <div class="rounded bg-label-success dash-cust-tile px-3 py-2 h-100">
                            <span class="d-block h4 mb-0 dash-cust-num text-success">{{ $fmt($sum['new_this_month']) }}</span>
                            <small>pasang baru {{ now()->translatedFormat('F') }}</small>
                        </div>
                    </div>
                </div>

                {{-- Nonaktif di tombol tersendiri. --}}
                <button type="button" class="btn btn-outline-secondary w-100 d-flex justify-content-between align-items-center"
                        data-bs-toggle="collapse" data-bs-target="#dash-inactive" aria-expanded="false" aria-controls="dash-inactive">
                    <span><i class="bx bx-user-x me-1" aria-hidden="true"></i>Nonaktif / putus</span>
                    <span class="badge bg-secondary">{{ $fmt($sum['inactive']) }}</span>
                </button>
                <small class="d-block text-muted mt-1">Tidak dihitung di angka aktif.</small>
            </div>

            {{-- Kanan: perbandingan antar desa --}}
            <div class="col-lg-7">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <h3 class="h6 mb-0">Aktif per desa <span class="text-muted fw-normal">({{ $villages->count() }} desa)</span></h3>
                    <div class="d-flex gap-2">
                        <label for="dash-village-search" class="visually-hidden">Cari desa</label>
                        <input type="search" id="dash-village-search" class="form-control form-control-sm" placeholder="Cari desa" style="max-width: 9.5rem;" data-village-search>
                        <div class="btn-group btn-group-sm" role="group" aria-label="Urutkan desa">
                            <button type="button" class="btn btn-outline-primary active" data-village-sort="active" aria-pressed="true">Terbanyak</button>
                            <button type="button" class="btn btn-outline-primary" data-village-sort="name" aria-pressed="false">A–Z</button>
                        </div>
                    </div>
                </div>

                @if($villages->isEmpty())
                    <x-empty text="Belum ada data desa pelanggan." />
                @else
                    <ol class="list-unstyled mb-0 dash-village-list" data-village-list>
                        @foreach($ranked as $i => $row)
                            <li class="dash-village {{ $village === $row['key'] ? 'is-current' : '' }}"
                                data-name="{{ mb_strtolower($row['name']) }}" data-active="{{ $row['active'] }}" data-rank="{{ $i }}"
                                data-last="{{ $row['key'] === \App\Services\Customer\CustomerStatsService::NO_VILLAGE ? 1 : 0 }}">
                                <div class="d-flex align-items-center gap-2 mb-1">
                                    <span class="dash-village-rank text-muted small">{{ $i + 1 }}</span>
                                    <a href="{{ route('billings.dashboard', ['village' => $row['key']] + $periodQuery) }}"
                                       class="text-body dash-village-name text-truncate me-auto" title="Lihat angka desa {{ $row['name'] }}">{{ $row['name'] }}</a>
                                    @if($row['isolir'] > 0)
                                        <span class="badge bg-label-warning">{{ $fmt($row['isolir']) }} isolir</span>
                                    @endif
                                    @if($row['new_this_month'] > 0)
                                        <span class="badge bg-label-success">+{{ $fmt($row['new_this_month']) }} baru</span>
                                    @endif
                                    <a href="{{ route('customers.index', ['status' => 'active', 'village' => $row['key']]) }}"
                                       class="fw-semibold dash-cust-num text-nowrap">
                                        {{ $fmt($row['active']) }}<span class="visually-hidden"> pelanggan aktif di {{ $row['name'] }}</span>
                                    </a>
                                    <small class="text-muted dash-cust-num text-end" style="width: 2.75rem;">{{ number_format($pct($row['active'], max(1, $allActive)), 0) }}%</small>
                                </div>
                                <div class="dash-cust-bar dash-village-bar" aria-hidden="true">
                                    <span class="bg-primary" style="width: {{ $pct($row['active'] - $row['isolir'], $maxActive) }}%"></span>
                                    @if($row['isolir'] > 0)
                                        <span class="bg-warning" style="width: {{ $pct($row['isolir'], $maxActive) }}%"></span>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                    <p class="text-muted small mb-0 mt-2 d-none" data-village-empty>Tidak ada desa dengan nama itu.</p>
                @endif
            </div>
        </div>

        <div class="collapse mt-4" id="dash-inactive">
            <div class="rounded border p-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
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
                                       class="d-flex justify-content-between gap-2 rounded bg-label-secondary px-2 py-1">
                                        <span class="text-truncate">{{ $row['name'] }}</span>
                                        <strong class="dash-cust-num">{{ $fmt($row['inactive']) }}</strong>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @endif
            </div>
        </div>
    </div>
</section>

@push('scripts')
<script>
(() => {
    const list = document.querySelector('[data-village-list]');
    if (!list) return;
    const items = [...list.children];
    const search = document.querySelector('[data-village-search]');
    const empty = document.querySelector('[data-village-empty]');
    const sorters = document.querySelectorAll('[data-village-sort]');

    sorters.forEach((btn) => btn.addEventListener('click', () => {
        const byName = btn.dataset.villageSort === 'name';
        sorters.forEach((b) => { b.classList.toggle('active', b === btn); b.setAttribute('aria-pressed', b === btn); });
        items.sort((a, b) => byName
            ? (a.dataset.last - b.dataset.last) || a.dataset.name.localeCompare(b.dataset.name, 'id')
            : a.dataset.rank - b.dataset.rank);
        list.append(...items);
    }));

    search?.addEventListener('input', () => {
        const q = search.value.trim().toLowerCase();
        let shown = 0;
        items.forEach((li) => { const hit = li.dataset.name.includes(q); li.hidden = !hit; shown += hit; });
        empty?.classList.toggle('d-none', shown > 0);
    });

    // Desa terpilih terlihat di daftar tanpa menggulir halaman.
    const current = list.querySelector('.is-current');
    if (current) list.scrollTop = current.offsetTop - 8;
})();
</script>
@endpush
