{{--
    Kartu filter berbentuk form GET. Isi field filter di slot; tombol
    Cari & Reset sudah disediakan.
    <x-filter :action="route('customers.index')"> ... </x-filter>
--}}
@props([
    'action' => url()->current(),
])

<div class="card mb-4 d-print-none">
    <div class="card-body">
        <form method="GET" action="{{ $action }}" role="search" aria-label="Filter data">
            <div class="row g-3 align-items-end">

                {{ $slot }}

                <div class="col-md-auto d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="bx bx-search me-1" aria-hidden="true"></i>Cari
                    </button>

                    @if(collect(request()->query())->except('page')->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty())
                        <a href="{{ $action }}" class="btn btn-outline-secondary">Reset</a>
                    @endif
                </div>

            </div>
        </form>
    </div>
</div>
