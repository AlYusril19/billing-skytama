{{--
    Kartu filter berbentuk form GET. Isi field filter di slot.
    Tanpa tombol Cari: hasil diperbarui otomatis saat pilihan diubah atau saat
    berhenti mengetik (assets/js/live.js, [data-live-filter]). Tombol submit
    tetap ada tapi tersembunyi, untuk Enter, pembaca layar, dan bila JS mati.

    <x-filter :action="route('customers.index')"> ... </x-filter>
    <x-filter :live="false">  → muat ulang halaman penuh (mis. dashboard ber-grafik).
--}}
@props([
    'action' => url()->current(),
    'live' => true,
])

<div class="card mb-4 d-print-none">
    <div class="card-body">
        <form method="GET" action="{{ $action }}" role="search" aria-label="Filter data"
              @if($live) data-live-filter @else data-auto-submit-form @endif>
            <div class="row g-3 align-items-end">

                {{ $slot }}

                <div class="col-md-auto d-flex gap-2 align-items-center" data-filter-sync>
                    <button type="submit" class="visually-hidden">Terapkan filter</button>
                    <span class="spinner-border spinner-border-sm text-primary d-none" data-filter-busy role="status">
                        <span class="visually-hidden">Memuat…</span>
                    </span>

                    @if(collect(request()->query())->except('page')->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty())
                        <a href="{{ $action }}" class="btn btn-outline-secondary">
                            <i class="bx bx-reset me-1" aria-hidden="true"></i>Reset
                        </a>
                    @endif
                </div>

            </div>
        </form>
    </div>
</div>
