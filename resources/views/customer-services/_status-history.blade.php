{{--
    Riwayat status layanan (aktif / suspend / putus): siapa, kapan, lewat mana.
    Param: $service, $entries (dari App\Services\CustomerService\ServiceStatusHistory).
--}}
@php($entries = $entries ?? [])
<details class="small mt-1">
    <summary class="text-primary" style="cursor: pointer;">
        Riwayat status ({{ count($entries) }})
        @if($service->updater)
            <span class="text-muted">· terakhir diubah {{ $service->updater->name }}, {{ $service->updated_at?->format('d/m/Y H:i') }}</span>
        @endif
    </summary>

    @if($entries === [])
        <p class="text-muted mb-0 mt-2">Belum ada catatan perubahan status.</p>
    @else
        <ul class="list-unstyled mt-2 mb-0 border-start ps-3">
            @foreach($entries as $e)
                <li class="mb-2">
                    <div class="d-flex flex-wrap align-items-center gap-1">
                        @if($e['from'])
                            <x-status-badge type="service" :status="$e['from']" />
                            <i class="bx bx-right-arrow-alt" aria-label="menjadi"></i>
                        @endif
                        @if($e['to'])<x-status-badge type="service" :status="$e['to']" />@endif
                        <span class="text-muted">{{ $e['at']->format('d/m/Y H:i') }}</span>
                    </div>
                    <div>
                        oleh <strong>{{ $e['actor'] }}</strong> · {{ $e['via'] }}
                    </div>
                    @if($e['network'])
                        <div class="text-muted">
                            Diajukan {{ $e['network']['requested_by'] ?? 'sistem' }}
                            @if($e['network']['approved_by']) · disetujui {{ $e['network']['approved_by'] }} @endif
                        </div>
                    @endif
                    @if($e['note'])<div class="text-muted">Alasan: {{ $e['note'] }}</div>@endif
                </li>
            @endforeach
        </ul>
        @can('audit.view')
            <a href="{{ route('audit-logs.index', ['module' => 'services', 'search' => $service->service_number]) }}" class="d-inline-block mt-1">Lihat semua perubahan di Riwayat Aktivitas</a>
        @endcan
    @endif
</details>
