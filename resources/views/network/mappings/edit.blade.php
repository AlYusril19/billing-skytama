@extends('layouts.app')

@section('title', 'Pemetaan PPPoE')

@section('content')

@php($connection = $service->connection)
@php($back = \App\Services\Network\NetworkQueryService::mappingReturnQuery(request()->query()))

<x-page-header :title="'Pemetaan PPPoE '.$service->service_number"
               :subtitle="$service->customer->name.' · '.($service->package?->name ?? '-')">
    <x-slot:actions>
        <x-button.cancel :href="route('network.mappings.index', $back)">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

@if($routers->isEmpty())
    <div class="alert alert-warning" role="alert">
        Belum ada router aktif.
        @can('network.routers.manage')<a href="{{ route('network.routers.create') }}">Tambah router</a> terlebih dahulu.@endcan
    </div>
@endif

<div class="row g-4">
    <div class="col-lg-7">
        <form action="{{ route('network.mappings.update', $service) }}" method="POST" novalidate>
            @csrf
            @method('PUT')
            @foreach($back as $key => $value)
                <input type="hidden" name="back[{{ $key }}]" value="{{ $value }}">
            @endforeach

            <x-card title="Router & Secret" subtitle="Secret dicek langsung ke router saat disimpan. Billing tidak membuat atau menghapus secret.">
                @if($errors->any())
                    <div class="alert alert-danger" role="alert">
                        <ul class="mb-0 ps-3">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <x-form.select name="network_router_id" label="Router" required
                               :options="$routers->pluck('name', 'id')->all()"
                               :selected="$connection?->network_router_id ?? ($routers->count() === 1 ? $routers->first()->id : '')" />

                <x-form.input name="pppoe_username" label="Username PPPoE (nama secret)" required
                              :value="$connection?->pppoe_username" list="secret-suggestions" autocomplete="off"
                              help="Saran diambil dari secret yang belum dipetakan pada sinkronisasi terakhir router terpilih." />
                <datalist id="secret-suggestions"></datalist>

                <x-form.textarea name="notes" label="Catatan">{{ $connection?->notes }}</x-form.textarea>

                <x-slot:footer>
                    <div class="d-flex flex-wrap gap-2">
                        <x-button.save>Simpan Pemetaan</x-button.save>
                        <button type="submit" name="next" value="1" class="btn btn-outline-primary"
                                title="Simpan, lalu langsung buka layanan berikutnya pada filter daftar yang sama">
                            <i class="bx bx-skip-next me-1" aria-hidden="true"></i>Simpan &amp; petakan berikutnya
                        </button>
                    </div>
                </x-slot:footer>
            </x-card>
        </form>
    </div>

    <div class="col-lg-5">
        <x-card title="Status Saat Ini">
            <dl class="row mb-0">
                <dt class="col-5">Status Billing</dt>
                <dd class="col-7"><x-status-badge type="service" :status="$service->status" /></dd>
                <dt class="col-5">Status Jaringan</dt>
                <dd class="col-7"><x-status-badge type="network" :status="$connection ? $connection->networkState() : 'unmapped'" /></dd>
                <dt class="col-5">Profile</dt>
                <dd class="col-7">{{ $connection?->secret_profile ?? '-' }}</dd>
                <dt class="col-5">Profile asal</dt>
                <dd class="col-7">{{ $connection?->original_profile ?? '-' }}</dd>
                <dt class="col-5">IP / Uptime</dt>
                <dd class="col-7">{{ $connection?->ppp_address ?? '-' }} {{ $connection?->ppp_uptime ? '· '.\App\Support\RouterOsUptime::days($connection->ppp_uptime) : '' }}</dd>
                <dt class="col-5">Dipetakan</dt>
                <dd class="col-7">{{ $connection?->mapped_at ? $connection->mapped_at->format('d/m/Y H:i').' · '.($connection->mapper?->name ?? '-') : '-' }}</dd>
            </dl>

            @if($connection?->isMapped())
                <form action="{{ route('network.mappings.destroy', $service) }}" method="POST" class="mt-3"
                      onsubmit="return confirm('Hapus pemetaan PPPoE layanan ini? Secret di router tidak diubah.');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-outline-danger">Hapus Pemetaan</button>
                </form>
            @endif
        </x-card>
    </div>
</div>

@endsection

@push('scripts')
<script>
(function () {
    const suggestions = @json($suggestions);
    const select = document.getElementById('network_router_id');
    const list = document.getElementById('secret-suggestions');

    function fill() {
        list.innerHTML = '';
        (suggestions[select.value] || []).forEach(function (name) {
            const option = document.createElement('option');
            option.value = name;
            list.appendChild(option);
        });
    }

    select?.addEventListener('change', fill);
    if (select) fill();
})();
</script>
@endpush
