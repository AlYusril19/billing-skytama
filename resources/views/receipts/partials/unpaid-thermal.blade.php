{{--
    Keterangan tagihan belum dibayar untuk kwitansi 58mm. $unpaid dari UnpaidBillingsSummary::forCustomer().
    Dihitung saat dicetak, jadi cetak ulang selalu menampilkan kondisi terbaru.
--}}
@if($unpaid)
    <hr class="hr">
    @if($unpaid['count'] > 0)
        <div class="c b" data-unpaid>{{ $L['unpaid'] ?? 'TAGIHAN BELUM DIBAYAR' }}</div>
        <div class="c sm">per {{ $unpaid['as_of']->format('d/m/Y H:i') }}</div>
        @foreach($unpaid['items'] as $u)
            <div class="item">
                <div class="row"><span>{{ $u['period'] ?? '-' }}</span><span>{{ $rp($u['outstanding']) }}</span></div>
                <div class="sm">{{ $u['invoice_number'] }} · @if($u['overdue'])<span class="b">lewat jatuh tempo</span>@elseif($u['due_date'])jatuh tempo {{ $u['due_date']->format('d/m/Y') }}@endif</div>
            </div>
        @endforeach
        @if($unpaid['more'] > 0)<div class="sm">+{{ $unpaid['more'] }} tagihan lain</div>@endif
        <div class="row b" style="margin-top:3px"><span>Total belum dibayar</span><span>{{ $rp($unpaid['total']) }}</span></div>
        <div class="sm" style="margin-top:2px">Mohon dibayar paling lambat tanggal jatuh tempo.</div>
    @else
        <div class="c sm" data-unpaid-none>Tidak ada tagihan lain yang belum dibayar<br>per {{ $unpaid['as_of']->format('d/m/Y H:i') }}.</div>
    @endif
@endif
