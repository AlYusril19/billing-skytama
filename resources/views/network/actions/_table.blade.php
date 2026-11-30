{{-- Tabel tindakan jaringan. $actions: koleksi / paginator NetworkAction --}}
<div class="table-responsive">
    <table class="table table-hover mb-0">
        <caption class="visually-hidden">Tindakan suspend / restore jaringan, terbaru di atas</caption>
        <thead>
            <tr>
                <th scope="col">Waktu</th>
                <th scope="col">Pelanggan / Layanan</th>
                <th scope="col">Tindakan</th>
                <th scope="col">PPPoE / Router</th>
                <th scope="col">Status</th>
                <th scope="col" class="text-end">Aksi</th>
            </tr>
        </thead>
        <tbody>
            @forelse($actions as $action)
                <tr>
                    <td class="small text-nowrap">
                        <x-time :at="$action->created_at" />
                        <span class="text-muted d-block">{{ $action->sourceLabel() }}</span>
                    </td>
                    <td>
                        <span class="fw-semibold">{{ $action->service?->customer?->name ?? '-' }}</span>
                        <small class="text-muted d-block">{{ $action->service?->service_number }}</small>
                    </td>
                    <td>{{ $action->typeLabel() }}</td>
                    <td class="small">
                        {{ $action->pppoe_username }}
                        <span class="text-muted d-block">{{ $action->router?->name ?? '-' }}</span>
                    </td>
                    <td>
                        <x-status-badge type="action" :status="$action->status" />
                        @if($action->error && in_array($action->status, ['failed', 'approved', 'cancelled'], true))
                            <small class="text-{{ $action->status === 'failed' ? 'danger' : 'muted' }} d-block" style="max-width: 260px;">{{ \Illuminate\Support\Str::limit($action->error, 100) }}</small>
                        @endif
                    </td>
                    <td class="text-end text-nowrap">
                        @if($action->status === 'pending_approval')
                            @can('network.actions.approve')
                            <form action="{{ route('network.actions.approve', $action) }}" method="POST" class="d-inline">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-primary">Setujui<span class="visually-hidden"> {{ $action->typeLabel() }} {{ $action->pppoe_username }}</span></button>
                            </form>
                            @endcan
                        @endif
                        <a href="{{ route('network.actions.show', $action) }}" class="btn btn-sm btn-outline-secondary">Detail<span class="visually-hidden"> tindakan {{ $action->id }}</span></a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6"><x-empty text="Belum ada tindakan jaringan." /></td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
