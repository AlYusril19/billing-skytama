@extends('layouts.app')

@section('title', 'Saran Pasangan PPPoE')

@section('content')

@php
    $high = \App\Services\Network\PppoeMatchSuggester::HIGH_SCORE;
    $suggestions = $result['suggestions'];
    $syncTimes = collect($result['synced_at'])->filter();
@endphp

<x-page-header title="Saran Pasangan PPPoE"
               subtitle="Layanan yang belum dipetakan dicocokkan dengan secret yang belum dipakai berdasarkan kemiripan nama. Periksa, centang yang benar, lalu petakan sekaligus.">
    <x-slot:actions>
        <x-button.cancel :href="route('network.mappings.index', ['state' => 'unmapped'])">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<x-filter :action="route('network.mappings.suggestions')" :live="false">
    <div class="col-md-3">
        <label for="filter-router" class="form-label">Router</label>
        <select id="filter-router" name="router_id" class="form-select">
            <option value="">Semua router aktif</option>
            @foreach($routers as $router)
                <option value="{{ $router->id }}" @selected((string) request('router_id') === (string) $router->id)>{{ $router->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-3">
        <label for="filter-min-score" class="form-label">Kemiripan minimal</label>
        <select id="filter-min-score" name="min_score" class="form-select">
            @foreach([40, 55, 70, 85] as $value)
                <option value="{{ $value }}" @selected($minScore === $value)>{{ $value }}%{{ $value === \App\Services\Network\PppoeMatchSuggester::MIN_SCORE ? ' (bawaan)' : '' }}</option>
            @endforeach
        </select>
    </div>
</x-filter>

<div class="alert alert-info small" role="note">
    {{ $result['services_count'] }} layanan belum dipetakan · {{ $result['secrets_count'] }} secret belum dipakai
    · <strong>{{ count($suggestions) }} saran</strong>.
    Data secret dari sinkron terakhir{{ $syncTimes->isNotEmpty() ? ' ('.$syncTimes->min()->format('d/m H:i').')' : '' }}; router tidak dihubungi sampai Anda menyimpan.
    Pasangan ≥ {{ $high }}% yang tidak ambigu sudah dicentang. Secret tetap dicek ke router saat disimpan.
</div>

@if($suggestions === [])
    <x-card>
        <x-empty text="Tidak ada saran. Turunkan kemiripan minimal, jalankan Sinkron router, atau petakan manual." />
    </x-card>
@else
<form action="{{ route('network.mappings.suggestions.store') }}" method="POST" novalidate>
    @csrf
    <input type="hidden" name="router_id" value="{{ request('router_id') }}">
    <input type="hidden" name="min_score" value="{{ request('min_score') }}">

    <x-table>
        <caption class="visually-hidden">Saran pasangan layanan dan PPPoE secret</caption>
        <thead>
            <tr>
                <th scope="col" class="text-center">
                    <input type="checkbox" class="form-check-input" id="check-all" aria-label="Centang semua saran" data-check-all>
                </th>
                <th scope="col">Pelanggan / Layanan</th>
                <th scope="col">Secret yang disarankan</th>
                <th scope="col">Kemiripan</th>
            </tr>
        </thead>
        <tbody>
            @foreach($suggestions as $row)
                @php
                    $service = $row['service'];
                    $sid = $service->id;
                    $checked = $row['score'] >= $high && ! $row['ambiguous'];
                    $badge = $row['score'] >= $high ? 'success' : ($row['score'] >= 70 ? 'warning' : 'secondary');
                @endphp
                <tr>
                    <td class="text-center">
                        <input type="hidden" name="pairs[{{ $sid }}][score]" value="{{ $row['score'] }}">
                        <input type="checkbox" class="form-check-input" name="pairs[{{ $sid }}][apply]" value="1" data-pair-check
                               id="pair-{{ $sid }}" @checked($checked)
                               aria-label="Petakan {{ $service->service_number }} ke secret terpilih">
                    </td>
                    <td>
                        <label for="pair-{{ $sid }}" class="fw-semibold mb-0">{{ $service->customer->name }}</label>
                        <small class="text-muted d-block">
                            {{ $service->service_number }} · {{ $service->package?->name ?? '-' }}
                            @if($service->customer->alias) · alias {{ $service->customer->alias }} @endif
                        </small>
                    </td>
                    <td>
                        <select name="pairs[{{ $sid }}][choice]" class="form-select form-select-sm" aria-label="Secret untuk {{ $service->service_number }}">
                            <option value="{{ $row['router']->id }}|{{ $row['secret']['name'] }}">
                                {{ $row['secret']['name'] }} · {{ $row['router']->name }} ({{ $row['score'] }}%)
                            </option>
                            @foreach($row['alternatives'] as $alt)
                                <option value="{{ $alt['router_id'] }}|{{ $alt['name'] }}">
                                    {{ $alt['name'] }} · {{ $routers->firstWhere('id', $alt['router_id'])?->name ?? '-' }} ({{ $alt['score'] }}%)
                                </option>
                            @endforeach
                        </select>
                        <small class="text-muted d-block">
                            Profile {{ $row['secret']['profile'] ?? '-' }}@if($row['secret']['disabled']) · <span class="text-warning">secret disabled</span>@endif
                        </small>
                    </td>
                    <td class="text-nowrap">
                        <span class="badge bg-label-{{ $badge }}">{{ $row['score'] }}%</span>
                        <small class="text-muted d-block">{{ $row['reason'] }}</small>
                        @if($row['ambiguous'])
                            <small class="text-warning d-block" title="Ada secret lain dengan skor hampir sama. Pilih yang benar di kolom secret.">ambigu, cek lagi</small>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </x-table>

    <div class="d-flex flex-wrap align-items-center gap-3 mt-3">
        <x-button.save>Petakan yang dicentang</x-button.save>
        <small class="text-muted"><span data-checked-count>0</span> dicentang · maksimal {{ \App\Services\Network\PppoeMatchSuggester::MAX_PER_SUBMIT }} sekali simpan.</small>
    </div>
</form>
@endif

@endsection

@push('scripts')
<script>
    (() => {
        const all = document.querySelector('[data-check-all]');
        const boxes = [...document.querySelectorAll('[data-pair-check]')];
        const counter = document.querySelector('[data-checked-count]');
        const update = () => {
            const n = boxes.filter((b) => b.checked).length;
            if (counter) counter.textContent = n;
            if (all) {
                all.checked = boxes.length > 0 && n === boxes.length;
                all.indeterminate = n > 0 && n < boxes.length;
            }
        };
        all?.addEventListener('change', () => { boxes.forEach((b) => { b.checked = all.checked; }); update(); });
        boxes.forEach((b) => b.addEventListener('change', update));
        update();
    })();
</script>
@endpush
