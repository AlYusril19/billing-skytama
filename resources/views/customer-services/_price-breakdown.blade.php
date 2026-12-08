{{-- Rincian harga dedicated / mitra (read-only). $breakdown dari DedicatedPricing::compute(); $title opsional. --}}
@if($breakdown)
<div class="border rounded p-3 small">
    @if($title ?? null)<p class="fw-semibold mb-2">{{ $title }}</p>@endif
    <table class="table table-sm mb-0">
        <tbody>
            <tr>
                <td>Harga pokok
                    @if(($breakdown['bandwidth_down'] ?? null) || ($breakdown['bandwidth_up'] ?? null))
                        <span class="text-muted">({{ $breakdown['bandwidth_down'] ?? '-' }}/{{ $breakdown['bandwidth_up'] ?? $breakdown['bandwidth_down'] ?? '-' }} Mbps)</span>
                    @endif
                </td>
                <td class="text-end text-nowrap">Rp {{ number_format((float) $breakdown['base_price'], 0, ',', '.') }}</td>
            </tr>
            @foreach($breakdown['components'] ?? [] as $c)
                <tr>
                    <td>{{ $c['name'] }}
                        <span class="text-muted">
                            @if(($c['type'] ?? '') === 'percent'){{ rtrim(rtrim(number_format((float) $c['value'], 4, ',', '.'), '0'), ',') }}% @endif
                            {{ \App\Services\CustomerService\DedicatedPricing::basisLabel($c, $breakdown['components']) }}
                        </span>
                    </td>
                    <td class="text-end text-nowrap">Rp {{ number_format((float) ($c['amount'] ?? 0), 0, ',', '.') }}</td>
                </tr>
            @endforeach
            <tr class="fw-semibold">
                <td>Total per bulan</td>
                <td class="text-end text-nowrap">Rp {{ number_format((float) $breakdown['total'], 0, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>
</div>
@endif
