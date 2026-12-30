{{-- Isi dropdown lonceng header (dimuat AJAX saat dibuka: assets/js/notifications.js). --}}
<div class="dropdown-header d-flex align-items-center justify-content-between py-2 px-3 border-bottom">
    <span class="fw-semibold text-body fs-6">Notifikasi</span>
    @if($summary['unread'] > 0)
        <form method="POST" action="{{ route('inbox.read-all') }}" data-inbox-read-all>
            @csrf
            <button type="submit" class="btn btn-link btn-sm p-0">Tandai semua dibaca</button>
        </form>
    @endif
</div>

@if($summary['approval_items'])
    <div class="px-3 py-2 border-bottom bg-lighter">
        <small class="text-muted d-block mb-1">Approval menunggu tindakan Anda ({{ $summary['approvals'] }})</small>
        @foreach($summary['approval_items'] as $item)
            <a href="{{ $item['url'] }}" class="d-flex justify-content-between align-items-center small py-1 text-body">
                <span class="text-truncate me-2">{{ ucfirst($item['label']) }}</span>
                <span class="badge rounded-pill bg-warning">{{ $item['count'] }}</span>
            </a>
        @endforeach
    </div>
@endif

@if($items->isEmpty())
    <p class="text-center text-muted small py-4 mb-0">Tidak ada notifikasi baru.</p>
@else
    <ul class="list-group list-group-flush inbox-dropdown-list">
        @foreach($items as $n)
            @include('notifications._item', ['n' => $n, 'compact' => true])
        @endforeach
    </ul>
@endif

<div class="border-top p-2">
    <a href="{{ route('inbox.index') }}" class="btn btn-sm btn-primary w-100">Buka Pusat Notifikasi</a>
</div>
